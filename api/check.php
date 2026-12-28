<?php
// POST photo (+ turnstile): a quick, cheap look at the photo before any preview
// is made. Says whether it shows the outside of a house, suggests a box around
// the main house, and whether its ground floor is already brick.
declare(strict_types=1);
require __DIR__ . '/_lib/bootstrap.php';
Vis::boot();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') Vis::fail(405, 'bad_request', 'Use POST.');

Vis::requireBudget();
Vis::requireHuman();
Vis::spendAllowance('checks');
$img = Vis::uploadedPhoto();
$small = Imaging::jpeg(Imaging::fit($img, 768), 80);

$question = <<<TXT
You check photos for a house-insulation preview tool. Look at the photo and reply with JSON only, no other text:
{"is_house_exterior": true or false, "problem": "" or a short reason, "main_house_box": [ymin, xmin, ymax, xmax], "ground_floor_brick": true or false}
- is_house_exterior: true only if the photo shows the outside front or side of a house or bungalow, taken from outside.
- problem: if false, say briefly what the photo shows instead (for example "an interior room", "a document", "a person", "too dark to see").
- main_house_box: the single house the photo is mainly of (usually the one nearest the centre, in a terrace or semi-detached pair only that one home), as integers from 0 to 1000, covering its whole front from the ground to the top of the roof and from its left edge to its right edge, not the neighbours.
- ground_floor_brick: true if the main house's ground-floor front wall is mostly exposed brick now.
TXT;

try {
    $r = vis_provider()->ask($small, $question);
} catch (Throwable $e) {
    Vis::aiFailed($e);
    Vis::refundAllowance('checks');
    Vis::fail(502, 'ai_failed', "We couldn't check your photo just now. Please try again in a minute.", Vis::aiDetail());
}
Vis::recordCost($r['cost_usd'], false);

$text = trim(preg_replace('/^```(json)?|```$/m', '', $r['text']) ?? '');
$j = json_decode($text, true);
if (!is_array($j) && preg_match('/\{.*\}/s', $text, $m)) $j = json_decode($m[0], true);
if (!is_array($j)) Vis::fail(502, 'ai_failed', "We couldn't check your photo just now. Please try again in a minute.");

if (empty($j['is_house_exterior'])) {
    Vis::fail(422, 'not_house', "This photo doesn't look like the front of a house. Please take one from across the road, in daylight, with the whole front of the house in the frame.", ['problem' => (string) ($j['problem'] ?? '')]);
}

$box = null;
if (isset($j['main_house_box']) && is_array($j['main_house_box']) && count($j['main_house_box']) === 4) {
    [$y0, $x0, $y1, $x1] = array_map(fn ($v) => max(0, min(1000, (int) $v)) / 1000, $j['main_house_box']);
    if ($x1 - $x0 > .1 && $y1 - $y0 > .1) $box = [$x0, $y0, $x1, $y1];
}
Vis::ok([
    'box' => $box ?? [.1, .1, .9, .95],
    'boxSuggested' => $box !== null,
    'groundFloorBrick' => !empty($j['ground_floor_brick']),
] + Vis::status());
