<?php
declare(strict_types=1);

/** Image helpers on GD: load, resize, crop, and blend an edited crop back in. */
final class Imaging
{
    /** How far past the box the edit fades out, as a share of the box's longer side. */
    public const FADE = 0.025;

    /** Loads a JPEG, PNG or WebP and turns it upright using its EXIF orientation. */
    public static function load(string $path): ?GdImage
    {
        $info = @getimagesize($path);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) return null;
        if ($info[0] * $info[1] > 40_000_000) return null; // refuse absurd sizes before decoding
        $img = @imagecreatefromstring((string) file_get_contents($path));
        if (!$img) return null;
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $exif = @exif_read_data($path);
            $o = (int) ($exif['Orientation'] ?? 1);
            if ($o === 3) $img = imagerotate($img, 180, 0);
            elseif ($o === 6) $img = imagerotate($img, -90, 0);
            elseif ($o === 8) $img = imagerotate($img, 90, 0);
        }
        return $img;
    }

    public static function fromBytes(string $bytes): ?GdImage
    {
        $img = @imagecreatefromstring($bytes);
        return $img ?: null;
    }

    /** Scales down so the long edge is at most $max pixels. */
    public static function fit(GdImage $img, int $max): GdImage
    {
        $w = imagesx($img); $h = imagesy($img);
        $s = $max / max($w, $h);
        if ($s >= 1) return self::flatten($img);
        return self::resize($img, (int) round($w * $s), (int) round($h * $s));
    }

    public static function resize(GdImage $img, int $w, int $h): GdImage
    {
        $out = imagecreatetruecolor($w, $h);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $img, 0, 0, 0, 0, $w, $h, imagesx($img), imagesy($img));
        return $out;
    }

    private static function flatten(GdImage $img): GdImage
    {
        return self::resize($img, imagesx($img), imagesy($img));
    }

    public static function jpeg(GdImage $img, int $quality = 86): string
    {
        ob_start();
        imagejpeg($img, null, $quality);
        return (string) ob_get_clean();
    }

    /** @param array{0:int,1:int,2:int,3:int} $r x, y, w, h */
    public static function crop(GdImage $img, array $r): GdImage
    {
        [$x, $y, $w, $h] = $r;
        $out = imagecreatetruecolor($w, $h);
        imagecopy($out, $img, 0, 0, $x, $y, $w, $h);
        return $out;
    }

    /** The output shape the image model supports that is closest to w:h. */
    public static function closestAspect(int $w, int $h): string
    {
        $options = ['1:1' => 1, '4:5' => .8, '5:4' => 1.25, '3:4' => .75, '4:3' => 4 / 3, '2:3' => 2 / 3, '3:2' => 1.5, '9:16' => 9 / 16, '16:9' => 16 / 9, '21:9' => 21 / 9];
        $r = $w / max(1, $h);
        $best = '1:1'; $bestD = INF;
        foreach ($options as $k => $v) {
            $d = abs(log($r / $v));
            if ($d < $bestD) { $bestD = $d; $best = $k; }
        }
        return $best;
    }

    /**
     * The area sent for editing: the marked box plus a margin on every side,
     * kept inside the photo. Box and result are in pixels: [x, y, w, h].
     * @param array{0:int,1:int,2:int,3:int} $box
     * @return array{0:int,1:int,2:int,3:int}
     */
    public static function withMargin(array $box, int $W, int $H, float $margin = .12): array
    {
        [$x, $y, $w, $h] = $box;
        $mx = (int) round($w * $margin); $my = (int) round($h * $margin);
        $x0 = max(0, $x - $mx); $y0 = max(0, $y - $my);
        $x1 = min($W, $x + $w + $mx); $y1 = min($H, $y + $h + $my);
        return [$x0, $y0, $x1 - $x0, $y1 - $y0];
    }

    /**
     * Widens or deepens $rect (more of the photo around it) so its shape is
     * exactly one the image model makes. Then the model doesn't have to
     * reframe the picture to fit, which is one way houses came back moved.
     * Where the photo runs out it settles for the nearest shape that fits.
     * @param array{0:int,1:int,2:int,3:int} $rect
     * @return array{0:int,1:int,2:int,3:int}
     */
    public static function toModelShape(array $rect, int $W, int $H): array
    {
        [$x, $y, $w, $h] = $rect;
        $aspects = ['1:1' => 1, '4:5' => .8, '5:4' => 1.25, '3:4' => .75, '4:3' => 4 / 3, '2:3' => 2 / 3, '3:2' => 1.5, '9:16' => 9 / 16, '16:9' => 16 / 9, '21:9' => 21 / 9];
        $best = $rect; $bestD = INF;
        foreach ($aspects as $a) {
            // Only ever grow the rect, so the house and its margin stay inside
            $nw = max($w, (int) round($h * $a)); $nh = max($h, (int) round($w / $a));
            if ($nw / $nh > $a) $nh = (int) round($nw / $a); else $nw = (int) round($nh * $a);
            if ($nw > $W || $nh > $H) continue;
            $d = ($nw * $nh) / max(1, $w * $h); // least extra photo wins
            if ($d < $bestD) {
                $bestD = $d;
                $nx = max(0, min($W - $nw, $x - intdiv($nw - $w, 2)));
                $ny = max(0, min($H - $nh, $y - intdiv($nh - $h, 2)));
                $best = [$nx, $ny, $nw, $nh];
            }
        }
        return $best;
    }

    /**
     * Puts an edited copy of $rect back over $base. Inside the marked box the edit
     * shows in full; in a short band just outside it the edit fades out, so everything
     * beyond (the neighbours) stays exactly as photographed. The edit's
     * colours are first nudged to match the original in that margin, so the seam
     * doesn't show if the model shifted the overall tone.
     * @param array{0:int,1:int,2:int,3:int} $rect area the edit covers, in base pixels
     * @param array{0:int,1:int,2:int,3:int} $box  marked house box, in base pixels
     */
    /**
     * How well the outlines (windows, doors, roof edges) inside $box line up
     * between two same-sized pictures, from -1 to 1. An edit that keeps the
     * house where it was scores well above 0.15 even when the wall texture
     * changes; one where the AI redrew the scene from another angle scores
     * near 0. $box is [x, y, w, h].
     */
    public static function structureMatch(GdImage $a, GdImage $b, array $box, int $n = 24): float
    {
        $outline = function (GdImage $im) use ($box, $n): array {
            $s = imagecreatetruecolor($n, $n);
            imagecopyresampled($s, $im, 0, 0, (int) $box[0], (int) $box[1], $n, $n, max(1, (int) $box[2]), max(1, (int) $box[3]));
            $g = [];
            for ($y = 0; $y < $n; $y++) {
                for ($x = 0; $x < $n; $x++) {
                    $c = imagecolorat($s, $x, $y);
                    $g[$y][$x] = 0.299 * (($c >> 16) & 255) + 0.587 * (($c >> 8) & 255) + 0.114 * ($c & 255);
                }
            }
            $e = [];
            for ($y = 0; $y < $n - 1; $y++) {
                for ($x = 0; $x < $n - 1; $x++) {
                    $e[] = abs($g[$y][$x + 1] - $g[$y][$x]) + abs($g[$y + 1][$x] - $g[$y][$x]);
                }
            }
            return $e;
        };
        $p = $outline($a);
        $q = $outline($b);
        $k = count($p);
        $mp = array_sum($p) / $k;
        $mq = array_sum($q) / $k;
        $sxy = $sxx = $syy = 0.0;
        for ($i = 0; $i < $k; $i++) {
            $dx = $p[$i] - $mp;
            $dy = $q[$i] - $mq;
            $sxy += $dx * $dy;
            $sxx += $dx * $dx;
            $syy += $dy * $dy;
        }
        if ($sxx < 1e-6 || $syy < 1e-6) return 1.0; // a plain wall: nothing to compare
        return $sxy / sqrt($sxx * $syy);
    }

    /**
     * Lines an AI edit back up with the photo it was made from. Image models
     * sometimes hand the picture back zoomed or nudged (more often when there
     * are many finishes and reference photos to follow), and pasting that
     * straight in shows two roofs, doubled windows and broken corners. This
     * finds the stretch and shift that best line the edit's outlines up with
     * the photo's inside $box, then redraws the edit that way. Where the moved
     * edit doesn't reach, the photo itself shows. Both pictures are the same
     * size; $box is [x, y, w, h].
     * @return array{0:GdImage, 1:array{sx:float, sy:float, dx:float, dy:float}}
     */
    public static function alignTo(GdImage $orig, GdImage $edit, array $box): array
    {
        $W = imagesx($orig); $H = imagesy($orig);
        [$bx, $by, $bw, $bh] = array_map('floatval', $box);
        $cx = $bx + $bw / 2; $cy = $by + $bh / 2;
        $best = ['sx' => 1.0, 'sy' => 1.0, 'dx' => 0.0, 'dy' => 0.0];

        // Coarse to fine: each pass looks around the last pass's best guess.
        // [grid cells across the box, scale changes, shift range in cells, aspect tweaks]
        $passes = [
            [28, self::steps(0.78, 1.28, 21, true), 7, [1.0]],
            [56, self::steps(-0.03, 0.03, 5), 3, [0.97, 0.985, 1.0, 1.015, 1.03]],
        ];
        $bestScore = $identityScore = -INF;
        foreach ($passes as $i => [$n, $scales, $range, $aspects]) {
            $cell = max($bw, $bh) / $n;
            $o = self::edgeGrid($orig, $bx, $by, $bw, $bh, $cell);
            // The edit's grid covers the whole picture, so moved outlines can still be found
            $e = self::edgeGrid($edit, 0, 0, $W, $H, $cell);
            $identityScore = self::score($o, $e, $bx, $by, $cell, $cx, $cy, 1.0, 1.0, 0.0, 0.0);
            $start = $best;
            $bestScore = self::score($o, $e, $bx, $by, $cell, $cx, $cy, $start['sx'], $start['sy'], $start['dx'], $start['dy']);
            foreach ($scales as $sv) {
                foreach ($aspects as $a) {
                    $sx = $i === 0 ? $sv : $start['sx'] * (1 + $sv);
                    $sy = $i === 0 ? $sv : $start['sy'] * (1 + $sv) * $a;
                    for ($ty = -$range; $ty <= $range; $ty++) {
                        for ($tx = -$range; $tx <= $range; $tx++) {
                            $dx = $start['dx'] + $tx * $cell;
                            $dy = $start['dy'] + $ty * $cell;
                            $sc = self::score($o, $e, $bx, $by, $cell, $cx, $cy, $sx, $sy, $dx, $dy);
                            if ($sc > $bestScore) {
                                $bestScore = $sc;
                                $best = ['sx' => $sx, 'sy' => $sy, 'dx' => $dx, 'dy' => $dy];
                            }
                        }
                    }
                }
            }
        }

        // Then fine-tune each of the four numbers in turn on a fine grid, in ever smaller steps
        $cell = max($bw, $bh) / 128;
        $o = self::edgeGrid($orig, $bx, $by, $bw, $bh, $cell);
        $e = self::edgeGrid($edit, 0, 0, $W, $H, $cell);
        $f = fn (array $t): float => self::score($o, $e, $bx, $by, $cell, $cx, $cy, $t['sx'], $t['sy'], $t['dx'], $t['dy']);
        $identityScore = $f(['sx' => 1.0, 'sy' => 1.0, 'dx' => 0.0, 'dy' => 0.0]);
        $bestScore = $f($best);
        $step = ['sx' => 0.016, 'sy' => 0.016, 'dx' => 2 * $cell, 'dy' => 2 * $cell];
        for ($round = 0; $round < 4; $round++) {
            for ($sweep = 0; $sweep < 3; $sweep++) {
                $better = false;
                foreach ($step as $k => $st) {
                    foreach ([-1, 1] as $sign) {
                        $t = $best;
                        $t[$k] += $sign * $st;
                        $sc = $f($t);
                        if ($sc > $bestScore) { $bestScore = $sc; $best = $t; $better = true; }
                    }
                }
                if (!$better) break;
            }
            foreach ($step as $k => $st) $step[$k] = $st / 2;
        }

        // Already in line (or only a hair out): keep the edit exactly as it came
        $moved = abs($best['sx'] - 1) > 0.006 || abs($best['sy'] - 1) > 0.006
            || abs($best['dx']) > 0.004 * max($bw, $bh) || abs($best['dy']) > 0.004 * max($bw, $bh);
        if (!$moved || $bestScore < $identityScore + 0.02) return [$edit, ['sx' => 1.0, 'sy' => 1.0, 'dx' => 0.0, 'dy' => 0.0]];

        // A photo point o shows in the edit at e = c + s * (o - c) + d
        $out = self::flatten($orig);
        $fx = fn (float $ex): float => ($ex - $cx - $best['dx']) / $best['sx'] + $cx;
        $fy = fn (float $ey): float => ($ey - $cy - $best['dy']) / $best['sy'] + $cy;
        $dx0 = max(0.0, $fx(0)); $dy0 = max(0.0, $fy(0));
        $dx1 = min((float) $W, $fx((float) imagesx($edit))); $dy1 = min((float) $H, $fy((float) imagesy($edit)));
        if ($dx1 - $dx0 < 2 || $dy1 - $dy0 < 2) return [$edit, $best];
        $sx0 = $cx + $best['sx'] * ($dx0 - $cx) + $best['dx'];
        $sy0 = $cy + $best['sy'] * ($dy0 - $cy) + $best['dy'];
        imagecopyresampled(
            $out, $edit,
            (int) round($dx0), (int) round($dy0), (int) round($sx0), (int) round($sy0),
            (int) round($dx1 - $dx0), (int) round($dy1 - $dy0),
            (int) round(($dx1 - $dx0) * $best['sx']), (int) round(($dy1 - $dy0) * $best['sy'])
        );
        return [$out, $best];
    }

    /** @return float[] */
    private static function steps(float $a, float $b, int $n, bool $log = false): array
    {
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $t = $n === 1 ? 0 : $i / ($n - 1);
            $out[] = $log ? exp(log($a) + (log($b) - log($a)) * $t) : $a + ($b - $a) * $t;
        }
        if ($log) $out[] = 1.0;
        return $out;
    }

    /**
     * Outline strength on a grid of square cells of $cell pixels over [x, y, w, h].
     * @return array{g:float[], nx:int, ny:int, x:float, y:float}
     */
    private static function edgeGrid(GdImage $im, float $x, float $y, float $w, float $h, float $cell): array
    {
        $nx = max(4, (int) round($w / $cell)); $ny = max(4, (int) round($h / $cell));
        $s = imagecreatetruecolor($nx, $ny);
        imagecopyresampled($s, $im, 0, 0, (int) round($x), (int) round($y), $nx, $ny, max(1, (int) round($w)), max(1, (int) round($h)));
        $l = [];
        for ($j = 0; $j < $ny; $j++) {
            for ($i = 0; $i < $nx; $i++) {
                $c = imagecolorat($s, $i, $j);
                $l[] = 0.299 * (($c >> 16) & 255) + 0.587 * (($c >> 8) & 255) + 0.114 * ($c & 255);
            }
        }
        $g = array_fill(0, $nx * $ny, 0.0);
        for ($j = 0; $j < $ny - 1; $j++) {
            for ($i = 0; $i < $nx - 1; $i++) {
                $k = $j * $nx + $i;
                $g[$k] = abs($l[$k + 1] - $l[$k]) + abs($l[$k + $nx] - $l[$k]);
            }
        }
        return ['g' => $g, 'nx' => $nx, 'ny' => $ny, 'x' => $x, 'y' => $y];
    }

    /** Correlation of the photo's outlines with the edit's, under one stretch and shift. */
    private static function score(array $o, array $e, float $bx, float $by, float $cell, float $cx, float $cy, float $sx, float $sy, float $dx, float $dy): float
    {
        $og = $o['g']; $eg = $e['g']; $enx = $e['nx']; $eny = $e['ny']; $onx = $o['nx']; $ony = $o['ny'];
        $n = 0; $sa = $sb = $saa = $sbb = $sab = 0.0;
        $inv = 1 / $cell;
        // Edit cell positions of the photo's cell centres (cell k's centre is at (k + .5) * cell)
        $exs = [];
        for ($i = 0; $i < $onx - 1; $i++) $exs[$i] = ($cx + $sx * ($bx + ($i + 0.5) * $cell - $cx) + $dx) * $inv - 0.5;
        for ($j = 0; $j < $ony - 1; $j++) {
            $fy = ($cy + $sy * ($by + ($j + 0.5) * $cell - $cy) + $dy) * $inv - 0.5;
            if ($fy < 0 || $fy >= $eny - 2) continue;
            $y0 = (int) $fy; $wy = $fy - $y0;
            $r0 = $y0 * $enx; $r1 = $r0 + $enx; $orow = $j * $onx;
            foreach ($exs as $i => $fx) {
                if ($fx < 0 || $fx >= $enx - 2) continue;
                $x0 = (int) $fx; $wx = $fx - $x0;
                $b = ($eg[$r0 + $x0] * (1 - $wx) + $eg[$r0 + $x0 + 1] * $wx) * (1 - $wy)
                    + ($eg[$r1 + $x0] * (1 - $wx) + $eg[$r1 + $x0 + 1] * $wx) * $wy;
                $a = $og[$orow + $i];
                $sa += $a; $sb += $b; $saa += $a * $a; $sbb += $b * $b; $sab += $a * $b; $n++;
            }
        }
        if ($n < 30) return -1.0;
        $va = $saa - $sa * $sa / $n; $vb = $sbb - $sb * $sb / $n;
        if ($va < 1e-6 || $vb < 1e-6) return 0.0;
        // Comparing fewer cells (the edit moved off the edge) counts slightly against
        return ($sab - $sa * $sb / $n) / sqrt($va * $vb) * min(1.0, 0.1 + $n / (($onx - 1) * ($ony - 1)));
    }

    public static function blendBack(GdImage $base, GdImage $edit, array $rect, array $box, ?float $fade = self::FADE): GdImage
    {
        [$rx, $ry, $rw, $rh] = $rect;
        $edit = self::resize($edit, $rw, $rh);
        $orig = self::crop($base, $rect);

        // Colour match, measured on the margin band (outside the box, inside the rect)
        [$bx, $by, $bw, $bh] = $box;
        $sum = [0, 0, 0, 0, 0, 0]; $n = 0;
        $step = max(2, (int) (min($rw, $rh) / 160));
        for ($y = 0; $y < $rh; $y += $step) {
            for ($x = 0; $x < $rw; $x += $step) {
                $gx = $rx + $x; $gy = $ry + $y;
                if ($gx >= $bx && $gx < $bx + $bw && $gy >= $by && $gy < $by + $bh) continue;
                $a = imagecolorat($edit, $x, $y); $b = imagecolorat($orig, $x, $y);
                $sum[0] += ($a >> 16) & 255; $sum[1] += ($a >> 8) & 255; $sum[2] += $a & 255;
                $sum[3] += ($b >> 16) & 255; $sum[4] += ($b >> 8) & 255; $sum[5] += $b & 255;
                $n++;
            }
        }
        if ($n > 50) {
            $d = [];
            for ($i = 0; $i < 3; $i++) $d[$i] = (int) max(-40, min(40, round(($sum[$i + 3] - $sum[$i]) / $n)));
            if ($d[0] || $d[1] || $d[2]) imagefilter($edit, IMG_FILTER_COLORIZE, $d[0], $d[1], $d[2]);
        }

        $out = self::flatten($base);
        // The inside of the box is copied straight across
        $ix = max($bx, $rx); $iy = max($by, $ry);
        $ix1 = min($bx + $bw, $rx + $rw); $iy1 = min($by + $bh, $ry + $rh);
        if ($ix1 > $ix && $iy1 > $iy) imagecopy($out, $edit, $ix, $iy, $ix - $rx, $iy - $ry, $ix1 - $ix, $iy1 - $iy);

        // Just outside the box the edit fades into the original. A short fade keeps the
        // edge clean: across a wide one the new and old walls show through each other
        // as a smeared double image. (null fades across the whole margin, as before.)
        $f = $fade === null ? PHP_INT_MAX : max(3, (int) round($fade * max($bw, $bh)));
        $fx0 = max($rx, $bx - $f); $fy0 = max($ry, $by - $f);
        $fx1 = min($rx + $rw, $bx + $bw + $f); $fy1 = min($ry + $rh, $by + $bh + $f);
        for ($y = 0; $y < $rh; $y++) {
            $gy = $ry + $y;
            for ($x = 0; $x < $rw; $x++) {
                $gx = $rx + $x;
                if ($gx >= $bx && $gx < $bx + $bw && $gy >= $by && $gy < $by + $bh) continue;
                $t = min(
                    self::ramp($gx, $bx, $fx0, $bx + $bw, $fx1),
                    self::ramp($gy, $by, $fy0, $by + $bh, $fy1)
                );
                if ($t <= 0) continue;
                $a = imagecolorat($edit, $x, $y); $b = imagecolorat($out, $gx, $gy);
                $t = $t * $t * (3 - 2 * $t); // smooth step
                $r = (int) ((($a >> 16) & 255) * $t + (($b >> 16) & 255) * (1 - $t));
                $g = (int) ((($a >> 8) & 255) * $t + (($b >> 8) & 255) * (1 - $t));
                $bl = (int) (($a & 255) * $t + ($b & 255) * (1 - $t));
                imagesetpixel($out, $gx, $gy, ($r << 16) | ($g << 8) | $bl);
            }
        }
        return $out;
    }

    /** 1 inside [b0, b1], falling to 0 at the rect's edges r0 and r1. */
    private static function ramp(int $v, int $b0, int $r0, int $b1, int $r1): float
    {
        if ($v >= $b0 && $v < $b1) return 1.0;
        if ($v < $b0) return $b0 > $r0 ? max(0.0, ($v - $r0) / ($b0 - $r0)) : 0.0;
        return $r1 > $b1 ? max(0.0, ($r1 - 1 - $v) / ($r1 - $b1)) : 0.0;
    }
}
