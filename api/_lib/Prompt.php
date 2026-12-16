<?php
declare(strict_types=1);

/** Turns the homeowner's choices (checked against finishes.json) into the AI instruction. */
final class Prompt
{
    /** Most reference photos sent with one preview. */
    private const MAX_REFS = 4;

    /** @var array<string,mixed> */
    private array $f;

    public function __construct(string $finishesJson)
    {
        $f = json_decode((string) file_get_contents($finishesJson), true);
        if (!is_array($f)) throw new RuntimeException('finishes.json unreadable');
        $this->f = $f;
    }

    /**
     * @param array<string,mixed> $choice  finish, colour, brickArea, brickColour, pointing, quoins, band, sills
     * @return array{text:string, refs:string[], summary:string}|null  null if the choice isn't one we offer
     */
    public function build(array $choice, string $mode, ?array $boxPct, string $root): ?array
    {
        $finish = $this->byId($this->f['finishes'], (string) ($choice['finish'] ?? ''));
        if (!$finish) return null;
        $colourList = !empty($finish['useBrickColours']) ? $this->f['brickColours'] : $finish['colours'];
        $colour = $this->byId($colourList, (string) ($choice['colour'] ?? ''));
        if (!$colour) return null;

        // Reference photos as [path, what it shows], most important first. Only the
        // first few are sent: every extra one gives the AI more pictures to mix up.
        $colourRefs = $colour['refs'] ?? [];
        $finishLabel = $finish['name'] . ' in ' . $colour['name'];
        $refs = [];
        if ($colourRefs) $refs[] = [$colourRefs[0], $finishLabel . ' on another house'];
        foreach (array_slice($finish['refs'] ?? [], 0, 1) as $r) $refs[] = [$r, 'a close-up of the ' . strtolower($finish['name']) . ' texture'];
        $spare = array_map(fn ($r) => [$r, $finishLabel], array_slice($colourRefs, 1));
        $summary = [$finish['name'] . ', ' . $colour['name']];

        $lines = [];
        $lines[] = 'Edit this photo of a house to show it after external wall insulation.';
        $lines[] = 'Keep the exact same framing: the house stays the same size and in exactly the same place in the picture, with the roof line, chimney, windows and doors where they are now. Do not zoom, crop, shift, tilt or redraw the house; only refinish its walls and add the details asked for below.';
        if ($mode === 'crop') {
            $lines[] = 'The photo is cropped around one house. Only change the house in the middle of the photo. If parts of neighbouring houses show at the edges, leave them exactly as they are.';
        } elseif ($boxPct) {
            [$x0, $y0, $x1, $y1] = array_map(fn ($v) => (int) round($v * 100), $boxPct);
            $lines[] = "Only change the house inside this area of the photo: from $x0% to $x1% of the width, measured from the left, and from $y0% to $y1% of the height, measured from the top. Neighbouring houses and everything outside that area must stay exactly as they are.";
        }
        // Brick slips all over need a pointing colour too
        $mainPointing = '';
        if (!empty($finish['useBrickColours'])) {
            $p = $this->byId($this->f['pointing'], (string) ($choice['pointing'] ?? ''));
            if (!$p) return null;
            $mainPointing = ' with ' . strtolower($p['name']) . ' pointing';
            $summary[0] .= ', ' . strtolower($p['name']) . ' pointing';
        }
        $lines[] = sprintf(
            'Apply %s in %s (%s)%s to the external walls, matching the reference images. The finish looks like this: %s',
            $finish['name'], $colour['name'], $colour['description'] ?? $colour['name'], $mainPointing, $finish['texture']
        );

        $area = $this->byId($this->f['brickAreas'], (string) ($choice['brickArea'] ?? 'none'));
        $slipArea = $area && $area['id'] !== 'none' && !empty($area['instruction']) && ($finish['group'] ?? '') !== 'brick';
        // The insulation goes over any brick on the house front now, so old brick
        // (porch piers, under a bay, a brick ground floor) must not survive the edit
        $lines[] = (!empty($choice['brickNow']) ? 'Part of the house front is exposed brick in the photo now. ' : '')
            . 'This finish covers every wall face of the house front' . ($slipArea ? ', except the brick slip area described below' : '')
            . ', including any brick or stone showing on the house now, such as brick piers either side of the front door or porch, brick around or under a bay window, or a brick ground floor: the insulation goes over it, so none of the old brick or stone may be left showing on the house. Only garden walls, steps and paths keep their brick or stone.';
        if ($slipArea) {
            $brick = $this->byId($this->f['brickColours'], (string) ($choice['brickColour'] ?? ''));
            $point = $this->byId($this->f['pointing'], (string) ($choice['pointing'] ?? ''));
            if (!$brick || !$point) return null;
            $lines[] = sprintf('Apply genuine brick slips in %s (%s) with %s pointing to %s; the rest of the walls get the main finish.', $brick['name'], $brick['description'], strtolower($point['name']), $area['instruction']);
            // Where the brick stops: over each ground-floor window and door a soldier course
            // (bricks on end), then one horizontal course, then the main finish. Going on up
            // to the first-floor sills looked too tall.
            if ($area['id'] === 'ground-floor') {
                $lines[] = 'Height of the brick slips: over the top of each ground-floor window and the front door, lay one row of bricks standing on end (a soldier course), then exactly one ordinary horizontal row of bricks above it, and stop the brick there in one straight level line across the whole front. Everything above that line, including the wall between the ground floor and the first-floor windows, gets the main finish, not brick. Do not run the brick up to the first-floor window sills.';
            }
            // Old brick that is already there gets covered too: the insulation goes over it,
            // so none of the old brick, and no patch of render, may show in that area
            $lines[] = (!empty($choice['brickNow']) ? 'The ground floor is already partly or fully exposed brick in the photo. ' : '')
                . 'The new brick slips go over any brick that is there now as well as over any render: replace every bit of existing brickwork in that area with the new slips, so they look fresh and new, in one even colour with crisp, clean pointing, and none of the old brick is left showing. The slips must fill that whole area edge to edge with no gaps, no leftover render and no leftover old brick, and wrap around the outside corners and porch sides so each face is the same brick.';
            foreach (array_slice($brick['refs'] ?? [], 0, 1) as $r) $refs[] = [$r, $brick['name'] . ' brick slips'];
            foreach (array_slice($area['refs'] ?? [], 0, 1) as $r) $refs[] = [$r, 'an example of brick slips on ' . strtolower($area['name'])];
            $summary[] = sprintf('%s brick slips (%s, %s pointing)', $area['name'], $brick['name'], strtolower($point['name']));
        }

        $details = [];
        $sills = false;
        $raised = false;
        foreach (['quoins' => 'quoins', 'band' => 'bands', 'sills' => 'sills'] as $key => $list) {
            $opt = $this->byId($this->f['details'][$list], (string) ($choice[$key] ?? 'none'));
            if (!$opt || $opt['id'] === 'none' || empty($opt['instruction'])) continue;
            $details[] = $opt['instruction'];
            foreach (array_slice($opt['refs'] ?? [], 0, 1) as $r) $refs[] = [$r, $opt['name'] . ($key === 'sills' ? ' sills' : ($key === 'quoins' ? ' quoins' : ''))];
            $summary[] = ($key === 'sills' ? $opt['name'] . ' sills' : $opt['name'] . ($key === 'quoins' ? ' quoins' : ''));
            if ($key === 'sills') $sills = true; else $raised = true;
        }
        // Ledges, hoods and bands already on the house get the new finish too, with tidy
        // ends: a band that stops short or a cut end left showing looks like a glitch
        $lines[] = 'Any existing ledge, hood, canopy edge or band on the walls (for example over the door, porch or bay window) is covered in the new finish along its whole length. Where it ends at a corner or at the side of the porch, its end is finished neatly in the same finish and returns into the wall: never leave a cut-off or exposed end, a strip of the old surface, or a patch of render showing beside brick slips. Where two finishes meet, the join is a straight, clean line.';
        if ($details) $lines[] = 'Also add: ' . implode('; ', $details) . '.' . ($raised ? ' Quoins and bands are in the same finish and colour as the walls.' : '') . ' Add these onto the existing walls without moving or resizing the roof, windows or doors to make room for them.';

        $lines[] = 'Keep everything else unchanged: roof, chimneys, gutters, downpipes, windows (same number, size, position, panes and frame colour), doors, the porch roof, garden, driveway, garden walls and railings, cars, sky, lighting, camera angle and framing.';
        $lines[] = 'Because the insulation adds thickness to the walls, show slightly deeper window and door reveals' . ($sills ? '.' : ' and new sills.');
        $lines[] = 'The result must look like a real photograph taken at the same moment. Do not add or remove anything.';

        // Keep the first few references that exist on disk (each adds a little cost
        // and one more picture to confuse), and say what each one is for
        $files = []; $labels = [];
        foreach (array_merge($refs, $spare) as [$r, $label]) {
            $p = $root . '/' . ltrim((string) $r, '/');
            if (!is_file($p) || in_array($p, $files, true) || count($files) >= self::MAX_REFS) continue;
            $files[] = $p;
            $labels[] = 'image ' . (count($files) + 1) . ' shows ' . $label;
        }
        $lines[] = 'The first image is the photo to edit, and your result must keep its framing.'
            . ($labels ? ' The other images only show the finishes to use (' . implode('; ', $labels) . '): copy only the finish from them, never their house, shape or framing.' : '');
        return ['text' => implode("\n", $lines), 'refs' => $files, 'summary' => implode('; ', $summary)];
    }

    /** @param array<int,array<string,mixed>> $list */
    private function byId(array $list, string $id): ?array
    {
        foreach ($list as $item) if (($item['id'] ?? '') === $id) return $item;
        return null;
    }
}
