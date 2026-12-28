<?php
// POST photo, box (x0,y0,x1,y1 as fractions), choice (JSON) (+ turnstile):
// makes the preview and sends it straight back. Nothing is saved.
declare(strict_types=1);
require __DIR__ . '/_lib/bootstrap.php';
Vis::boot();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') Vis::fail(405, 'bad_request', 'Use POST.');
@set_time_limit(150);

Vis::requireBudget();
Vis::requireHuman();

$choice = json_decode((string) ($_POST['choice'] ?? ''), true);
$box = json_decode((string) ($_POST['box'] ?? ''), true);
if (!is_array($choice) || !is_array($box) || count($box) !== 4) Vis::fail(400, 'bad_request', 'Something was missing from the request. Please start again.');
[$x0, $y0, $x1, $y1] = array_map(fn ($v) => max(0.0, min(1.0, (float) $v)), $box);
if ($x1 - $x0 < .05 || $y1 - $y0 < .05) Vis::fail(400, 'bad_request', 'Please draw the box around your house.');

$mode = (string) Vis::$cfg['mode'];
if (Vis::$isTest && in_array($_POST['mode'] ?? '', ['crop', 'describe'], true)) $mode = (string) $_POST['mode'];

$root = dirname(__DIR__);
$builder = new Prompt($root . '/assets/finishes/finishes.json');
$prompt = $builder->build($choice, $mode, [$x0, $y0, $x1, $y1], $root);
if (!$prompt) Vis::fail(400, 'bad_request', "That finish isn't one we offer. Please choose again.");

Vis::spendAllowance('previews');
$img = Vis::uploadedPhoto();
$W = imagesx($img); $H = imagesy($img);
$boxPx = [(int) round($x0 * $W), (int) round($y0 * $H), (int) round(($x1 - $x0) * $W), (int) round(($y1 - $y0) * $H)];
$refs = array_map(fn ($p) => (string) file_get_contents($p), $prompt['refs']);

// Below this, the AI has redrawn the house rather than refinished it (see
// Imaging::structureMatch; tested on 10 past jobs, good previews scored 0.26+)
const MIN_MATCH = 0.15;

/** Makes one preview in the given way. Null if the AI didn't answer at all. */
$make = function (string $how) use ($builder, $choice, $x0, $y0, $x1, $y1, $root, $mode, $prompt, $img, $W, $H, $boxPx, $refs): ?array {
    $p = $how === $mode ? $prompt : $builder->build($choice, $how, [$x0, $y0, $x1, $y1], $root);
    try {
        if ($how === 'crop') {
            // (b) Edit only the marked house plus a margin, then blend it back in
            $rect = Imaging::toModelShape(Imaging::withMargin($boxPx, $W, $H), $W, $H);
            $crop = Imaging::crop($img, $rect);
            $res = vis_provider()->edit(Imaging::jpeg($crop, 90), $refs, $p['text'], Imaging::closestAspect($rect[2], $rect[3]));
        } else {
            // (a) Send the whole photo with the marked area described in words
            $res = vis_provider()->edit(Imaging::jpeg($img, 90), $refs, $p['text'], Imaging::closestAspect($W, $H));
        }
    } catch (Throwable $e) {
        Vis::aiFailed($e);
        return null;
    }
    $cost = Vis::recordCost($res['cost_usd'], true);
    $edit = Imaging::fromBytes($res['jpeg']);
    if (!$edit) return ['out' => null, 'cost' => $cost, 'match' => 0.0];
    // The AI sometimes hands the picture back zoomed or nudged, more often the more
    // finishes it's asked for. Pasted in as it came, that shows a second roof and
    // doubled windows, so the edit is first lined back up with the photo.
    // Either way, outside the box and its margin the photo is put back exactly as it was
    if ($how === 'crop') {
        $inRect = [$boxPx[0] - $rect[0], $boxPx[1] - $rect[1], $boxPx[2], $boxPx[3]];
        [$edit, $moved] = Imaging::alignTo($crop, Imaging::resize($edit, $rect[2], $rect[3]), $inRect);
        $match = Imaging::structureMatch($crop, $edit, $inRect);
        $out = Imaging::blendBack($img, $edit, $rect, $boxPx);
    } else {
        [$full, $moved] = Imaging::alignTo($img, Imaging::resize($edit, $W, $H), $boxPx);
        $match = Imaging::structureMatch($img, $full, $boxPx);
        $margin = Imaging::withMargin($boxPx, $W, $H);
        $out = Imaging::blendBack($img, Imaging::crop($full, $margin), $margin, $boxPx);
    }
    return ['out' => $out, 'cost' => $cost, 'match' => $match, 'moved' => array_map(fn ($v) => round($v, 3), $moved)];
};

$tries = [];
$r = $make($mode);
if ($r === null) {
    Vis::refundAllowance('previews');
    Vis::fail(502, 'ai_failed', "Our preview service didn't respond. Please try again in a minute.", Vis::aiDetail());
}
$tries[] = [$mode, round($r['match'], 2), $r['moved'] ?? null];
$used = $mode;
$cost = $r['cost'];
if ($r['out'] === null || $r['match'] < MIN_MATCH) {
    // The AI moved things around: try once the other way before giving up
    $other = $mode === 'crop' ? 'describe' : 'crop';
    $r2 = $make($other);
    if ($r2 !== null) {
        $cost += $r2['cost'];
        $tries[] = [$other, round($r2['match'], 2), $r2['moved'] ?? null];
    }
    if ($r2 === null || $r2['out'] === null || $r2['match'] < MIN_MATCH) {
        Vis::refundAllowance('previews');
        Vis::fail(502, 'unclear', "We couldn't make a clear preview from this photo. One taken from straight across the road usually works best. You can try again, or ask us for a free quote.",
            Vis::$isTest ? ['tries' => $tries, 'costEur' => round($cost, 4)] : []);
    }
    $r = $r2;
    $used = $other;
}

Vis::ok([
    'image' => 'data:image/jpeg;base64,' . base64_encode(Imaging::jpeg($r['out'], 88)),
    'summary' => $prompt['summary'],
    'mode' => $used,
] + (Vis::$isTest ? ['costEur' => round($cost, 4), 'tries' => $tries, 'instruction' => $prompt['text']] : []) + Vis::status());
