<?php
// Shared set-up for the "See your home with a new finish" endpoints.
// Nothing here logs or stores photos: they are read from the upload, edited in
// memory and sent straight back.
declare(strict_types=1);

require __DIR__ . '/Imaging.php';
require __DIR__ . '/Gemini.php';
require __DIR__ . '/Prompt.php';

final class Vis
{
    /** @var array<string,mixed> */
    public static array $cfg = [];
    private static ?PDO $db = null;
    public static bool $isTest = false;
    /** The allowance this request has used, given back if the request then breaks. */
    private static ?string $spent = null;

    /** Loads the settings file that sits outside public_html (never in the repo). */
    public static function boot(): void
    {
        // Anything that breaks still answers in JSON the page understands; test runs
        // also get the error itself. Nothing about the photo is ever written out.
        set_exception_handler(function (Throwable $e): void {
            self::broke(get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
        });
        register_shutdown_function(function (): void {
            $e = error_get_last();
            if ($e && in_array($e['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE], true)) {
                self::broke($e['message'] . ' @ ' . basename((string) $e['file']) . ':' . $e['line']);
            }
        });
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');

        $path = getenv('VISUALISER_CONFIG') ?: dirname(__DIR__, 3) . '/private/visualiser-config.php';
        if (!is_file($path)) self::fail(503, 'unavailable', 'The preview is not set up yet.');
        $cfg = require $path;
        if (!is_array($cfg)) self::fail(503, 'unavailable', 'The preview is not set up yet.');
        self::$cfg = $cfg + [
            'enabled' => true,
            'allowed_origins' => [],
            'daily_previews' => 10,
            'daily_checks' => 40,
            'monthly_cap_eur' => 50.0,
            'usd_to_eur' => 0.92,
            'max_upload_bytes' => 6 * 1024 * 1024,
            'test_max_upload_bytes' => 20 * 1024 * 1024,
            'mode' => 'crop',
            'turnstile_secret' => '',
            'turnstile_site_key' => '',
            'test_token' => '',
        ];

        $token = $_SERVER['HTTP_X_TEST_TOKEN'] ?? '';
        self::$isTest = self::$cfg['test_token'] !== '' && is_string($token) && hash_equals((string) self::$cfg['test_token'], $token);

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && !self::$isTest) self::checkOrigin();
    }

    /** Only the website itself may call the endpoints from a browser. */
    private static function checkOrigin(): void
    {
        $allowed = (array) self::$cfg['allowed_origins'];
        if (!$allowed) return;
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        if (!in_array($origin, $allowed, true)) self::fail(403, 'bad_request', 'This request was not sent from the website.');
    }

    /** @param array<string,mixed> $extra */
    private static function broke(string $detail): void
    {
        try {
            if (self::$spent) self::refundAllowance(self::$spent);
        } catch (Throwable) {
        }
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['ok' => false, 'error' => 'server_error', 'message' => 'Something went wrong on our side. Please try again in a minute.']
            + (self::$isTest ? ['debug' => $detail] : []), JSON_UNESCAPED_SLASHES);
    }

    private static string $aiError = '';

    /** Notes why the AI call failed in the server's error log (no photo, no key). */
    public static function aiFailed(Throwable $e): void
    {
        self::$aiError = get_class($e) . ': ' . $e->getMessage();
        error_log('visualiser AI call failed: ' . self::$aiError);
    }

    /** The AI error, for test runs only. @return array<string,string> */
    public static function aiDetail(): array
    {
        return self::$isTest && self::$aiError !== '' ? ['detail' => self::$aiError] : [];
    }

    public static function fail(int $status, string $code, string $message, array $extra = []): never
    {
        http_response_code($status);
        echo json_encode(['ok' => false, 'error' => $code, 'message' => $message] + $extra, JSON_UNESCAPED_SLASHES);
        exit;
    }

    /** @param array<string,mixed> $data */
    public static function ok(array $data): never
    {
        echo json_encode(['ok' => true] + $data, JSON_UNESCAPED_SLASHES);
        exit;
    }

    public static function db(): PDO
    {
        if (self::$db) return self::$db;
        $c = self::$cfg['db'] ?? null;
        if (!is_array($c)) self::fail(503, 'unavailable', 'The preview is not set up yet.');
        try {
            $opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
            // MySQL counts rows an UPDATE matched, not only those it changed (see bump())
            if (str_starts_with((string) $c['dsn'], 'mysql:')) $opts[PDO::MYSQL_ATTR_FOUND_ROWS] = true;
            self::$db = new PDO((string) $c['dsn'], (string) ($c['user'] ?? ''), (string) ($c['pass'] ?? ''), $opts);
        } catch (Throwable) {
            self::fail(503, 'unavailable', 'The preview is resting for a moment.');
        }
        return self::$db;
    }

    /** One hashed key per visitor (their IP address, never stored in plain form). */
    public static function visitor(): string
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        return hash_hmac('sha256', $ip, (string) (self::$cfg['hash_secret'] ?? 'change-me'));
    }

    public static function monthCostEur(): float
    {
        // Always the first query of a request: if the tables aren't there yet, make them
        try {
            $st = self::db()->prepare('SELECT cost_micros FROM vis_month WHERE month = ?');
            $st->execute([gmdate('Y-m')]);
        } catch (PDOException) {
            self::db()->exec((string) file_get_contents(__DIR__ . '/schema.sql'));
            $st = self::db()->prepare('SELECT cost_micros FROM vis_month WHERE month = ?');
            $st->execute([gmdate('Y-m')]);
        }
        $micros = (int) ($st->fetchColumn() ?: 0);
        return $micros / 1e6;
    }

    /** Whether every key the live preview needs has been filled in (the stand-in AI needs none). */
    public static function keysSet(): bool
    {
        if ((self::$cfg['provider'] ?? 'gemini') === 'mock') return true;
        $set = fn ($v) => is_string($v) && $v !== '' && !str_starts_with($v, 'PASTE');
        return $set(self::$cfg['gemini']['api_key'] ?? '') && $set(self::$cfg['turnstile_site_key']) && $set(self::$cfg['turnstile_secret']);
    }

    /** Whether the feature is on, and how many previews this visitor has left today. */
    public static function status(): array
    {
        $on = (bool) self::$cfg['enabled'] && self::keysSet();
        $underCap = self::monthCostEur() < (float) self::$cfg['monthly_cap_eur'];
        $used = self::usedToday('previews');
        return [
            'available' => $on && $underCap,
            'reason' => !$on ? 'off' : (!$underCap ? 'cap' : ''),
            'remaining' => max(0, (int) self::$cfg['daily_previews'] - $used),
            'limit' => (int) self::$cfg['daily_previews'],
        ];
    }

    public static function usedToday(string $col): int
    {
        $st = self::db()->prepare("SELECT $col FROM vis_daily WHERE visitor = ? AND day = ?");
        $st->execute([self::visitor(), gmdate('Y-m-d')]);
        return (int) ($st->fetchColumn() ?: 0);
    }

    /** Counts one check or preview for this visitor today; refuses once the limit is reached. */
    public static function spendAllowance(string $col): void
    {
        if (self::$isTest) return;
        $limit = $col === 'previews' ? (int) self::$cfg['daily_previews'] : (int) self::$cfg['daily_checks'];
        if (self::usedToday($col) >= $limit) {
            self::fail(429, 'limit', "You've reached today's limit of previews. Please try again tomorrow, or ask us for a free quote.");
        }
        $db = self::db();
        $day = gmdate('Y-m-d');
        $v = self::visitor();
        self::bump(
            "UPDATE vis_daily SET $col = $col + 1 WHERE visitor = ? AND day = ?", [$v, $day],
            'INSERT INTO vis_daily (visitor, day, previews, checks) VALUES (?, ?, ?, ?)', [$v, $day, $col === 'previews' ? 1 : 0, $col === 'checks' ? 1 : 0]
        );
        self::$spent = $col;
        // Old counts are of no further use: clear them out now and then
        if (random_int(1, 50) === 1) $db->prepare('DELETE FROM vis_daily WHERE day < ?')->execute([gmdate('Y-m-d', time() - 3 * 86400)]);
    }

    /** Gives back a preview or check that failed on our side, so it doesn't use up the day's allowance. */
    public static function refundAllowance(string $col): void
    {
        if (self::$isTest) return;
        self::db()->prepare("UPDATE vis_daily SET $col = $col - 1 WHERE visitor = ? AND day = ? AND $col > 0")
            ->execute([self::visitor(), gmdate('Y-m-d')]);
    }

    /** Stops before calling the AI if this month's spending cap has been reached. */
    public static function requireBudget(): void
    {
        if (!(bool) self::$cfg['enabled'] || !self::keysSet()) {
            self::fail(503, 'unavailable', "The preview isn't available just now. We'd still be glad to give you a free quote.");
        }
        if (self::monthCostEur() >= (float) self::$cfg['monthly_cap_eur']) {
            self::fail(503, 'unavailable', "The preview is resting until next month. We'd still be glad to give you a free quote.");
        }
    }

    public static function recordCost(float $usd, bool $isPreview): float
    {
        $eur = $usd * (float) self::$cfg['usd_to_eur'];
        $micros = (int) round($eur * 1e6);
        $m = gmdate('Y-m');
        self::bump(
            'UPDATE vis_month SET cost_micros = cost_micros + ?, previews = previews + ? WHERE month = ?', [$micros, $isPreview ? 1 : 0, $m],
            'INSERT INTO vis_month (month, cost_micros, previews) VALUES (?, ?, ?)', [$m, $micros, $isPreview ? 1 : 0]
        );
        return $eur;
    }

    /** Adds to a counter row, creating it the first time (works on MySQL and SQLite). */
    private static function bump(string $update, array $up, string $insert, array $in): void
    {
        $db = self::db();
        $st = $db->prepare($update);
        $st->execute($up);
        if ($st->rowCount() > 0) return;
        try {
            $db->prepare($insert)->execute($in);
        } catch (PDOException) {
            // Another request created the row a moment ago: add to it instead
            $db->prepare($update)->execute($up);
        }
    }

    /** Cloudflare Turnstile: proves a person (not a script) is using the page. */
    public static function requireHuman(): void
    {
        if (self::$isTest) return;
        $secret = (string) self::$cfg['turnstile_secret'];
        if ($secret === '' && (self::$cfg['provider'] ?? '') === 'mock') return; // local testing only
        $token = (string) ($_POST['turnstile'] ?? '');
        if ($token === '') self::fail(403, 'bot', "The quick check that you're not a robot didn't finish. Please try again.");
        $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query(['secret' => $secret, 'response' => $token, 'remoteip' => $_SERVER['REMOTE_ADDR'] ?? '']),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
        ]);
        $res = json_decode((string) curl_exec($ch), true);
        curl_close($ch);
        if (!is_array($res) || empty($res['success'])) {
            self::fail(403, 'bot', "The quick check that you're not a robot didn't finish. Please try again.");
        }
    }

    /** The uploaded photo, checked, turned upright and re-encoded (which also drops its metadata). */
    public static function uploadedPhoto(): GdImage
    {
        $f = $_FILES['photo'] ?? null;
        if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $tooBig = in_array($f['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
            self::fail(400, $tooBig ? 'too_large' : 'bad_file', $tooBig ? 'That photo is too large. Please try a smaller one.' : "We couldn't read that photo. Please try a JPEG or PNG.");
        }
        $max = self::$isTest ? (int) self::$cfg['test_max_upload_bytes'] : (int) self::$cfg['max_upload_bytes'];
        if ((int) $f['size'] > $max) self::fail(413, 'too_large', 'That photo is too large. Please try a smaller one.');
        $img = Imaging::load((string) $f['tmp_name']);
        if (!$img) self::fail(415, 'bad_file', "We couldn't read that photo. Please try a JPEG or PNG.");
        return Imaging::fit($img, 1600);
    }
}
