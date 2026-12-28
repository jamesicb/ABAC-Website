<?php
declare(strict_types=1);

/**
 * The AI provider sits behind these two small interfaces, so another image
 * model (GPT Image, FLUX…) can be tried by adding one class and changing
 * 'provider' in the settings file.
 */
interface ImageEditor
{
    /**
     * @param string   $jpeg   the photo to edit
     * @param string[] $refs   reference images (raw bytes, any web format)
     * @return array{jpeg:string, cost_usd:float}
     */
    public function edit(string $jpeg, array $refs, string $instruction, string $aspect): array;
}

interface PhotoChecker
{
    /** @return array{cost_usd:float, text:string} */
    public function ask(string $jpeg, string $question): array;
}

final class ProviderError extends RuntimeException {}

/** Google Gemini: Nano Banana 2 (gemini-3.1-flash-image) for edits, a Flash-Lite model for the check. */
final class GeminiProvider implements ImageEditor, PhotoChecker
{
    private const BASE = 'https://generativelanguage.googleapis.com/v1beta';

    /** @param array<string,mixed> $cfg the 'gemini' block of the settings file */
    public function __construct(private array $cfg) {}

    public function edit(string $jpeg, array $refs, string $instruction, string $aspect): array
    {
        $model = (string) ($this->cfg['image_model'] ?? 'gemini-3.1-flash-image');
        $size = (string) ($this->cfg['image_size'] ?? '1K');
        $images = array_merge([['image/jpeg', $jpeg]], array_map(fn ($b) => [self::mime($b), $b], $refs));

        if (($this->cfg['api_style'] ?? 'interactions') === 'generate_content') {
            $parts = [['text' => $instruction]];
            foreach ($images as [$mime, $bytes]) $parts[] = ['inline_data' => ['mime_type' => $mime, 'data' => base64_encode($bytes)]];
            $res = $this->post("/models/$model:generateContent", [
                'contents' => [['role' => 'user', 'parts' => $parts]],
                'generationConfig' => ['responseModalities' => ['IMAGE'], 'imageConfig' => ['aspectRatio' => $aspect, 'imageSize' => $size]],
            ]);
        } else {
            $input = [['type' => 'text', 'text' => $instruction]];
            foreach ($images as [$mime, $bytes]) $input[] = ['type' => 'image', 'mime_type' => $mime, 'data' => base64_encode($bytes)];
            $res = $this->post('/interactions', [
                'model' => $model,
                'input' => $input,
                'response_format' => ['type' => 'image', 'mime_type' => 'image/jpeg', 'aspect_ratio' => $aspect, 'image_size' => $size],
                'generation_config' => ['thinking_level' => 'minimal'],
            ]);
        }
        $img = self::findImage($res);
        if ($img === null) throw new ProviderError('no image in reply');
        return ['jpeg' => $img, 'cost_usd' => $this->cost($res, true, count($images))];
    }

    public function ask(string $jpeg, string $question): array
    {
        $model = (string) ($this->cfg['check_model'] ?? 'gemini-3.1-flash-lite');
        if (($this->cfg['api_style'] ?? 'interactions') === 'generate_content') {
            $res = $this->post("/models/$model:generateContent", [
                'contents' => [['role' => 'user', 'parts' => [['text' => $question], ['inline_data' => ['mime_type' => 'image/jpeg', 'data' => base64_encode($jpeg)]]]]],
                'generationConfig' => ['responseMimeType' => 'application/json'],
            ]);
        } else {
            $res = $this->post('/interactions', [
                'model' => $model,
                'input' => [['type' => 'text', 'text' => $question], ['type' => 'image', 'mime_type' => 'image/jpeg', 'data' => base64_encode($jpeg)]],
            ]);
        }
        return ['text' => self::findText($res), 'cost_usd' => $this->cost($res, false, 1)];
    }

    /** @param array<string,mixed> $body */
    private function post(string $path, array $body): array
    {
        $key = (string) ($this->cfg['api_key'] ?? '');
        if ($key === '') throw new ProviderError('no API key');
        $ch = curl_init(self::BASE . $path);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: ' . $key],
            CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_SLASHES),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => (int) ($this->cfg['timeout'] ?? 90),
        ]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        if ($raw === false || $status >= 400) {
            // Only the status and Google's own reason are kept, never the request (which holds the photo)
            $why = $raw === false ? curl_error($ch) : '';
            $err = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($err) && is_array($err['error'] ?? null)) {
                $why = trim(($err['error']['status'] ?? '') . ' ' . substr((string) ($err['error']['message'] ?? ''), 0, 300));
            }
            curl_close($ch);
            throw new ProviderError(trim("HTTP $status $why"));
        }
        curl_close($ch);
        $res = json_decode((string) $raw, true);
        if (!is_array($res)) throw new ProviderError('unreadable reply');
        return $res;
    }

    /** The first image anywhere in the reply (covers both API styles). */
    private static function findImage(array $res): ?string
    {
        $found = null;
        $stack = [$res];
        while ($stack && $found === null) {
            $node = array_pop($stack);
            if (!is_array($node)) continue;
            $mime = $node['mime_type'] ?? $node['mimeType'] ?? '';
            if (isset($node['data']) && is_string($node['data']) && str_starts_with((string) $mime, 'image/')) {
                $found = base64_decode($node['data'], true) ?: null;
                break;
            }
            foreach ($node as $child) if (is_array($child)) $stack[] = $child;
        }
        return $found;
    }

    private static function findText(array $res): string
    {
        if (isset($res['output_text']) && is_string($res['output_text'])) return $res['output_text'];
        $out = '';
        array_walk_recursive($res, function ($v, $k) use (&$out) { if ($k === 'text' && is_string($v)) $out .= $v; });
        return $out;
    }

    /**
     * Cost of one call in US dollars, from the token counts in the reply where it
     * gives them, otherwise the estimates in the settings file.
     */
    private function cost(array $res, bool $isImage, int $images): float
    {
        $p = (array) ($this->cfg['prices'] ?? []);
        $usage = $res['usageMetadata'] ?? $res['usage_metadata'] ?? $res['usage'] ?? null;
        if (is_array($usage)) {
            $in = (int) ($usage['promptTokenCount'] ?? $usage['prompt_token_count'] ?? $usage['total_input_tokens'] ?? $usage['input_tokens'] ?? 0);
            $out = (int) ($usage['candidatesTokenCount'] ?? $usage['candidates_token_count'] ?? $usage['total_output_tokens'] ?? $usage['output_tokens'] ?? 0);
            $think = (int) ($usage['thoughtsTokenCount'] ?? $usage['thoughts_token_count'] ?? $usage['total_thought_tokens'] ?? 0);
            if ($in + $out > 0) {
                if ($isImage) {
                    return $in * (float) ($p['image_in_per_m'] ?? 0.50) / 1e6
                        + $out * (float) ($p['image_out_per_m'] ?? 60.0) / 1e6
                        + $think * (float) ($p['image_text_out_per_m'] ?? 3.0) / 1e6;
                }
                return $in * (float) ($p['check_in_per_m'] ?? 0.25) / 1e6 + ($out + $think) * (float) ($p['check_out_per_m'] ?? 1.50) / 1e6;
            }
        }
        return $isImage ? (float) ($p['preview_estimate_usd'] ?? 0.08) : (float) ($p['check_estimate_usd'] ?? 0.002);
    }

    private static function mime(string $bytes): string
    {
        if (str_starts_with($bytes, "\x89PNG")) return 'image/png';
        if (substr($bytes, 8, 4) === 'WEBP') return 'image/webp';
        return 'image/jpeg';
    }
}

/** Picks the provider named in the settings file. */
function vis_provider(): ImageEditor&PhotoChecker
{
    $cfg = Vis::$cfg;
    return match ($cfg['provider'] ?? 'gemini') {
        'gemini' => new GeminiProvider((array) ($cfg['gemini'] ?? [])),
        'mock' => (function () use ($cfg) {
            require_once __DIR__ . '/Mock.php';
            return new MockProvider((array) ($cfg['mock'] ?? []));
        })(),
        default => throw new ProviderError('unknown provider'),
    };
}
