<?php
require __DIR__ . '/auth.php';
start_api(['POST']);

$body     = read_json();
$name     = trim((string) ($body['full_name'] ?? ''));
$email    = strtolower(trim((string) ($body['email'] ?? '')));
$password = (string) ($body['password'] ?? '');
$confirm  = (string) ($body['confirm_password'] ?? '');

$errors = [];

if (!preg_match("/^\p{L}[\p{L} .'-]{1,99}$/u", $name)) {
    $errors[] = 'Enter your full name (2-100 letters; spaces, hyphens and apostrophes are fine).';
}
if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = 'Enter a valid email address.';
}
// bcrypt only uses the first 72 bytes of a password, so we cap it there.
if (strlen($password) < 8 || strlen($password) > 72) {
    $errors[] = 'Password must be 8 to 72 characters long.';
} elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
    $errors[] = 'Password must contain at least one letter and one number.';
}
if ($password !== $confirm) {
    $errors[] = 'Passwords do not match.';
}
if ($errors) {
    fail($errors);
}

try {
    $stmt = db()->prepare('INSERT INTO users (full_name, email, password_hash) VALUES (?, ?, ?)');
    $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
} catch (PDOException $e) {
    // 1062 = duplicate value in the UNIQUE email column. Checking the database
    // directly is safer than "SELECT first, then INSERT" because two sign-ups
    // at the same moment cannot both slip through.
    if (($e->errorInfo[1] ?? 0) === 1062) {
        fail('An account with that email already exists.', 409);
    }
    throw $e;
}

ok(['message' => 'Account created. You can log in now.'], 201);
