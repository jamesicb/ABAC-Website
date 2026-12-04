<?php
// POST photo, box (x0,y0,x1,y1 as fractions), choice (JSON) (+ turnstile):
// makes the preview and sends it straight back. Nothing is saved.
declare(strict_types=1);
require __DIR__ . '/_lib/bootstrap.php';
Vis::boot();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') Vis::fail(405, 'bad_request', 'Use POST.');
@set_time_limit(150);

Vis::requireHuman();
Vis::requireBudget();

$choice = json_decode((string) ($_POST['choice'] ?? ''), true);
$box = json_decode((string) ($_POST['box'] ?? ''), true);
if (!is_array($choice) || !is_array($box) || count($box) !== 4) Vis::fail(400, 'bad_request', 'Something was missing from the request. Please start again.');
[$x0, $y0, $x1, $y1] = array_map(fn ($v) => max(0.0, min(1.0, (float) $v)), $box);
if ($x1 - $x0 < .05 || $y1 - $y0 < .05) Vis::fail(400, 'bad_request', 'Please draw the box around your house.');

$mode = (string) Vis::$cfg['mode'];
if (Vis::$isTest && in_array($_POST['mode'] ?? '', ['crop', 'describe'], true)) $mode = (string) $_POST['mode'];

$root = dirname(__DIR__);
$prompt = (new Prompt($root . '/assets/finishes/finishes.json'))->build($choice, $mode, [$x0, $y0, $x1, $y1], $root);
if (!$prompt) Vis::fail(400, 'bad_request', "That finish isn't one we offer. Please choose again.");

Vis::spendAllowance('previews');
$img = Vis::uploadedPhoto();
$W = imagesx($img); $H = imagesy($img);
$boxPx = [(int) round($x0 * $W), (int) round($y0 * $H), (int) round(($x1 - $x0) * $W), (int) round(($y1 - $y0) * $H)];
$refs = array_map(fn ($p) => (string) file_get_contents($p), $prompt['refs']);

try {
    if ($mode === 'crop') {
        // (b) Edit only the marked house plus a margin, then blend it back in
        $rect = Imaging::withMargin($boxPx, $W, $H);
        $crop = Imaging::crop($img, $rect);
        $res = vis_provider()->edit(Imaging::jpeg($crop, 90), $refs, $prompt['text'], Imaging::closestAspect($rect[2], $rect[3]));
    } else {
        // (a) Send the whole photo with the marked area described in words
        $rect = [0, 0, $W, $H];
        $res = vis_provider()->edit(Imaging::jpeg($img, 90), $refs, $prompt['text'], Imaging::closestAspect($W, $H));
    }
} catch (Throwable) {
    Vis::refundAllowance('previews');
    Vis::fail(502, 'ai_failed', "Our preview service didn't respond. Please try again in a minute.");
}
$cost = Vis::recordCost($res['cost_usd'], true);

$edit = Imaging::fromBytes($res['jpeg']);
if (!$edit) {
    Vis::refundAllowance('previews');
    Vis::fail(502, 'ai_failed', "Our preview service didn't respond. Please try again in a minute.");
}
// Either way, outside the box and its margin the photo is put back exactly as it was
$margin = Imaging::withMargin($boxPx, $W, $H);
if ($mode === 'crop') {
    $out = Imaging::blendBack($img, $edit, $rect, $boxPx);
} else {
    $full = Imaging::resize($edit, $W, $H);
    $out = Imaging::blendBack($img, Imaging::crop($full, $margin), $margin, $boxPx);
}

Vis::ok([
    'image' => 'data:image/jpeg;base64,' . base64_encode(Imaging::jpeg($out, 88)),
    'summary' => $prompt['summary'],
    'mode' => $mode,
] + (Vis::$isTest ? ['costEur' => round($cost, 4), 'instruction' => $prompt['text']] : []) + Vis::status());
