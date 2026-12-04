<?php
declare(strict_types=1);

/** Turns the homeowner's choices (checked against finishes.json) into the AI instruction. */
final class Prompt
{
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

        $refs = array_merge($colour['refs'] ?? [], $finish['refs'] ?? []);
        $summary = [$finish['name'] . ', ' . $colour['name']];

        $lines = [];
        $lines[] = 'Edit this photo of a house to show it after external wall insulation.';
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
        if ($area && $area['id'] !== 'none' && !empty($area['instruction']) && ($finish['group'] ?? '') !== 'brick') {
            $brick = $this->byId($this->f['brickColours'], (string) ($choice['brickColour'] ?? ''));
            $point = $this->byId($this->f['pointing'], (string) ($choice['pointing'] ?? ''));
            if (!$brick || !$point) return null;
            $lines[] = sprintf('Apply genuine brick slips in %s (%s) with %s pointing to %s; the rest of the walls get the main finish.', $brick['name'], $brick['description'], strtolower($point['name']), $area['instruction']);
            $refs = array_merge($refs, array_slice($brick['refs'] ?? [], 0, 1), array_slice($area['refs'] ?? [], 0, 1));
            $summary[] = sprintf('%s brick slips (%s, %s pointing)', $area['name'], $brick['name'], strtolower($point['name']));
        }

        $details = [];
        $sills = false;
        $raised = false;
        foreach (['quoins' => 'quoins', 'band' => 'bands', 'sills' => 'sills'] as $key => $list) {
            $opt = $this->byId($this->f['details'][$list], (string) ($choice[$key] ?? 'none'));
            if (!$opt || $opt['id'] === 'none' || empty($opt['instruction'])) continue;
            $details[] = $opt['instruction'];
            $refs = array_merge($refs, array_slice($opt['refs'] ?? [], 0, 1));
            $summary[] = ($key === 'sills' ? $opt['name'] . ' sills' : $opt['name'] . ($key === 'quoins' ? ' quoins' : ''));
            if ($key === 'sills') $sills = true; else $raised = true;
        }
        if ($details) $lines[] = 'Also add: ' . implode('; ', $details) . '.' . ($raised ? ' Quoins and bands are in the same finish and colour as the walls.' : '');

        $lines[] = 'Keep everything else unchanged: roof, chimneys, gutters, downpipes, windows (same number, size, position, panes and frame colour), doors, porch, garden, driveway, walls and railings, cars, sky, lighting, camera angle and framing.';
        $lines[] = 'Because the insulation adds thickness to the walls, show slightly deeper window and door reveals' . ($sills ? '.' : ' and new sills.');
        $lines[] = 'The result must look like a real photograph taken at the same moment. Do not add or remove anything.';
        $lines[] = 'The first image is the photo to edit. The other images only show the finishes to use: do not copy anything else from them.';

        // Keep the first few references that exist on disk (each adds a little cost)
        $refs = array_values(array_unique($refs));
        $files = [];
        foreach ($refs as $r) {
            $p = $root . '/' . ltrim((string) $r, '/');
            if (is_file($p) && count($files) < 5) $files[] = $p;
        }
        return ['text' => implode("\n", $lines), 'refs' => $files, 'summary' => implode('; ', $summary)];
    }

    /** @param array<int,array<string,mixed>> $list */
    private function byId(array $list, string $id): ?array
    {
        foreach ($list as $item) if (($item['id'] ?? '') === $id) return $item;
        return null;
    }
}
