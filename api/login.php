<?php
require __DIR__ . '/auth.php';
start_api(['POST']);

$body     = read_json();
$email    = strtolower(trim((string) ($body['email'] ?? '')));
$password = (string) ($body['password'] ?? '');

$stmt = db()->prepare('SELECT user_id, password_hash FROM users WHERE email = ?');
$stmt->execute([$email]);
$user = $stmt->fetch();

// Same message for "no such email" and "wrong password" so we do not reveal which emails exist.
if (!$user || !password_verify($password, $user['password_hash'])) {
    fail('Incorrect email or password.', 401);
}

// A new session id after login stops "session fixation" attacks.
session_regenerate_id(true);
$_SESSION['user_id']    = (int) $user['user_id'];
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

ok(['csrf_token' => $_SESSION['csrf_token']]);
