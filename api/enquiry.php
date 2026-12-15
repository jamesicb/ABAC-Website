<?php
// POST (JSON): saves a quote enquiry to Supabase from the server.
// The page saves straight to Supabase first; it only comes here when that fails
// in the visitor's browser (a blocker, a flaky connection, a privacy setting),
// so the enquiry still reaches the quote_enquiries table. Uses the same public
// publishable key as js/home.js: it can add rows, never read them.
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

const SUPABASE_URL = 'https://tfnjbqnagdfrexoegbdi.supabase.co';
const SUPABASE_KEY = 'sb_publishable_YAYhL3jvYUOkC0zZqc7CRw_-E-zueFx';

function reply(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') reply(405, ['ok' => false, 'error' => 'POST only']);

// Only the website's own pages (same host) may use this from a browser.
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$host = $_SERVER['HTTP_HOST'] ?? '';
if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== preg_replace('/:\d+$/', '', $host)) {
    reply(403, ['ok' => false, 'error' => 'Not sent from the website']);
}

$in = json_decode((string) file_get_contents('php://input', false, null, 0, 20000), true);
if (!is_array($in)) reply(400, ['ok' => false, 'error' => 'Bad request']);

$text = static fn(string $k): string => is_string($in[$k] ?? null) ? trim($in[$k]) : '';
$row = [
    'name' => $text('name'),
    'phone' => $text('phone'),
    'email' => $text('email') !== '' ? $text('email') : null,
    'address' => $text('address'),
    'form' => $text('form') !== '' ? mb_substr($text('form'), 0, 100) : null,
];
$message = mb_substr($text('message'), 0, 1000);

// The same checks as the table (supabase/quote_enquiries.sql)
$len = static fn(?string $v): int => $v === null ? 0 : mb_strlen($v);
if ($len($row['name']) < 2 || $len($row['name']) > 200
    || $len($row['phone']) < 7 || $len($row['phone']) > 40
    || $len($row['address']) < 4 || $len($row['address']) > 500
    || $len($row['email']) > 254) {
    reply(422, ['ok' => false, 'error' => 'Check the details']);
}

function insert(array $row): array
{
    $ch = curl_init(SUPABASE_URL . '/rest/v1/quote_enquiries');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($row),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'apikey: ' . SUPABASE_KEY,
            'Prefer: return=minimal',
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_TIMEOUT => 12,
    ]);
    $body = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return [$status, $err !== '' ? $err : $body];
}

[$status, $detail] = insert($message !== '' ? $row + ['message' => $message] : $row);
// If the message column isn't there yet, save the rest
if ($status === 400 && $message !== '') [$status, $detail] = insert($row);

if ($status >= 200 && $status < 300) reply(200, ['ok' => true]);
error_log('enquiry.php: Supabase HTTP ' . $status . ' ' . substr($detail, 0, 300));
reply(502, ['ok' => false, 'error' => 'Supabase HTTP ' . $status]);
