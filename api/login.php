<?php
require __DIR__ . '/auth.php';
start_api(['POST']);

// After 5 wrong passwords for the same email, logins for that email wait 15 minutes.
const MAX_LOGIN_FAILURES   = 5;
const LOGIN_WINDOW_SECONDS = 900;

// Failed attempts are kept per email in a small temp file (email hash => timestamps), not in
// the session, because an attacker can simply throw the session cookie away.
// $action: 'read' just returns the recent failures, 'add' records one, 'clear' forgets them.
function login_failures(string $email, string $action): array
{
    $file = fopen(sys_get_temp_dir() . '/tf_tracker_login.json', 'c+');
    if ($file === false || !flock($file, LOCK_EX)) {
        throw new RuntimeException('Cannot open the login attempts file.');
    }
    $all = json_decode((string) stream_get_contents($file), true);
    $all = is_array($all) ? $all : [];

    // Forget attempts older than the window and keep the file small.
    $cutoff = time() - LOGIN_WINDOW_SECONDS;
    foreach ($all as $key => $times) {
        $recent = array_values(array_filter((array) $times, fn($t) => is_int($t) && $t > $cutoff));
        if ($recent) {
            $all[$key] = $recent;
        } else {
            unset($all[$key]);
        }
    }
    $all = array_slice($all, -2000, null, true);

    $key = hash('sha256', $email);
    if ($action === 'add') {
        $all[$key] = array_slice(array_merge($all[$key] ?? [], [time()]), -MAX_LOGIN_FAILURES);
    } elseif ($action === 'clear') {
        unset($all[$key]);
    }

    if ($action !== 'read') {
        $json = json_encode($all);
        rewind($file);
        if (fwrite($file, $json) !== strlen($json) || !ftruncate($file, strlen($json))) {
            throw new RuntimeException('Cannot save the login attempts file.');
        }
    }
    fclose($file); // also releases the lock
    return $all[$key] ?? [];
}

$body     = read_json();
$email    = strtolower(trim((string) ($body['email'] ?? '')));
$password = (string) ($body['password'] ?? '');

$failures = login_failures($email, 'read');
if (count($failures) >= MAX_LOGIN_FAILURES) {
    $wait = max(1, min($failures) + LOGIN_WINDOW_SECONDS - time());
    header('Retry-After: ' . $wait);
    fail('Too many failed login attempts. Please wait about ' . (int) ceil($wait / 60) . ' minute(s) and try again.', 429);
}

$stmt = db()->prepare('SELECT user_id, password_hash FROM users WHERE email = ?');
$stmt->execute([$email]);
$user = $stmt->fetch();

// Same message for "no such email" and "wrong password" so we do not reveal which emails exist.
if (!$user || !password_verify($password, $user['password_hash'])) {
    login_failures($email, 'add');
    fail('Incorrect email or password.', 401);
}
login_failures($email, 'clear');

// A new session id after login stops "session fixation" attacks.
session_regenerate_id(true);
$_SESSION['user_id']    = (int) $user['user_id'];
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

ok(['csrf_token' => $_SESSION['csrf_token']]);
