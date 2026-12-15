<?php
declare(strict_types=1);

/**
 * A stand-in for the AI, for building and testing the page without spending
 * anything. Turned on only by 'provider' => 'mock' in the settings file.
 */
final class MockProvider implements ImageEditor, PhotoChecker
{
    public function __construct(private array $cfg = []) {}

    public function edit(string $jpeg, array $refs, string $instruction, string $aspect): array
    {
        usleep((int) ($this->cfg['delay_ms'] ?? 1500) * 1000);
        if (!empty($this->cfg['fail'])) throw new ProviderError('mock failure');
        $img = Imaging::fromBytes($jpeg);
        if (!$img) throw new ProviderError('mock could not read');
        // A pale, smooth wash so the before/after difference is easy to see
        imagefilter($img, IMG_FILTER_GRAYSCALE);
        imagefilter($img, IMG_FILTER_BRIGHTNESS, 45);
        imagefilter($img, IMG_FILTER_COLORIZE, 18, 12, -6);
        imagefilter($img, IMG_FILTER_SMOOTH, 6);
        // For testing the check that previews line up: a redrawn (mirrored) scene
        static $calls = 0;
        $calls++;
        $flip = $this->cfg['flip'] ?? '';
        if ($flip === 'always' || ($flip === 'once' && $calls === 1)) imageflip($img, IMG_FLIP_HORIZONTAL);
        // For testing the line-up step: the picture handed back zoomed out and moved
        // down, as the real AI sometimes does (shows as a second roof if pasted in as is)
        if (!empty($this->cfg['reframe'])) {
            [$s, $dx, $dy] = (array) $this->cfg['reframe'] + [0.88, 0.0, 0.06];
            $w = imagesx($img); $h = imagesy($img);
            $out = imagecreatetruecolor($w, $h);
            imagefill($out, 0, 0, imagecolorallocate($out, 200, 200, 205));
            imagecopyresampled($out, $img, (int) round($w * (1 - $s) / 2 + $dx * $w), (int) round($h * (1 - $s) / 2 + $dy * $h), 0, 0, (int) round($w * $s), (int) round($h * $s), $w, $h);
            $img = $out;
        }
        return ['jpeg' => Imaging::jpeg($img, 85), 'cost_usd' => 0.0];
    }

    public function ask(string $jpeg, string $question): array
    {
        usleep((int) ($this->cfg['delay_ms'] ?? 1500) * 300);
        $notHouse = !empty($this->cfg['not_house']);
        return ['text' => json_encode([
            'is_house_exterior' => !$notHouse,
            'problem' => $notHouse ? 'an interior room' : '',
            'main_house_box' => [140, 180, 930, 820],
            'ground_floor_brick' => !empty($this->cfg['brick']),
        ]), 'cost_usd' => 0.0];
    }
}
