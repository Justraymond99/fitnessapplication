<?php
// Shared helpers included by every endpoint: JSON replies, sessions, login check, CSRF check,
// and a few small input checkers.
//
// Every JSON reply looks like one of these:
//   success: { "ok": true,  ...data }
//   failure: { "ok": false, "errors": ["Readable message", ...] }

require_once __DIR__ . '/db.php';

function send_json(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function ok(array $data = [], int $status = 200): never
{
    send_json(['ok' => true] + $data, $status);
}

function fail(array|string $errors, int $status = 422): never
{
    send_json(['ok' => false, 'errors' => (array) $errors], $status);
}

// Call this first in every endpoint. $methods is e.g. ['GET', 'POST'].
function start_api(array $methods): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');

    // Never show PHP errors or stack traces to the browser. Log them instead.
    ini_set('display_errors', '0');
    set_exception_handler(function (Throwable $e) {
        error_log((string) $e);
        fail('Something went wrong on the server. Please try again.', 500);
    });

    session_set_cookie_params([
        'httponly' => true,   // JavaScript cannot read the session cookie
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
    session_start();

    if (!in_array($_SERVER['REQUEST_METHOD'], $methods, true)) {
        header('Allow: ' . implode(', ', $methods));
        fail('That request method is not allowed.', 405);
    }

    // Anything that changes data must send the secret token from api/session.php.
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!hash_equals(csrf_token(), $sent)) {
            fail('Your session expired. Please refresh the page and try again.', 403);
        }
    }
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// The user id ALWAYS comes from the session, never from the browser.
function require_login(): int
{
    if (empty($_SESSION['user_id'])) {
        fail('Please log in first.', 401);
    }
    return (int) $_SESSION['user_id'];
}

// Reads the JSON body sent by fetch(). Returns an array.
function read_json(): array
{
    $body = json_decode(file_get_contents('php://input'), true);
    if (!is_array($body)) {
        fail('The request could not be read.', 400);
    }
    return $body;
}

// ---- Input checkers. Each returns the clean value, or null if it is not valid. ----

// A whole number between $min and $max (accepts 30 or "30").
function to_int(mixed $value, int $min, int $max): ?int
{
    if (!is_int($value) && !(is_string($value) && preg_match('/^\d{1,9}$/', trim($value)))) {
        return null;
    }
    $n = (int) $value;
    return ($n >= $min && $n <= $max) ? $n : null;
}

// A number (like 72.5) between $min and $max, rounded to 2 decimals.
function to_number(mixed $value, float $min, float $max): ?float
{
    if (!is_int($value) && !is_float($value) && !(is_string($value) && is_numeric($value))) {
        return null;
    }
    $n = (float) $value;
    return (is_finite($n) && $n >= $min && $n <= $max) ? round($n, 2) : null;
}

// A real calendar date written as YYYY-MM-DD.
function to_date(mixed $value): ?string
{
    // Check the shape first. This also rejects null bytes, which make createFromFormat() throw.
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}\z/', $value)) {
        return null;
    }
    $d = DateTime::createFromFormat('!Y-m-d', $value);
    return ($d && $d->format('Y-m-d') === $value) ? $value : null;
}

// The exercises on the Workouts page and their muscle group. If one is missing from the
// `exercises` table it is added the first time it is saved with sets and reps.
function bodyweight_exercises(): array
{
    return [
        'Push-Ups'      => 'Chest',
        'Squats'        => 'Legs',
        'Plank'         => 'Core',
        'Jumping Jacks' => 'Cardio',
        'Lunges'        => 'Legs',
        'Crunches'      => 'Core',
    ];
}
