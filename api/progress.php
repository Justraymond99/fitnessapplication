<?php
// GET  /api/progress.php  -> the logged-in user's weight/BMI history (newest first)
// POST /api/progress.php  -> save today's weight and height
//      { "weight_kg": 70.5, "height_cm": 175 }
//
// The database calculates BMI itself (a generated column in progress_logs), so we never
// do the maths in PHP. Height is stored in centimeters, as in the SQL file.
// BMI is a general screening number, not a medical diagnosis.
require __DIR__ . '/auth.php';
start_api(['GET', 'POST']);
$userId = require_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body   = read_json();
    $weight = to_number($body['weight_kg'] ?? null, 20, 500);
    $height = to_number($body['height_cm'] ?? null, 50, 250);
    $errors = [];
    if ($weight === null) {
        $errors[] = 'Weight must be a number from 20 to 500 kg.';
    }
    if ($height === null) {
        $errors[] = 'Height must be a number from 50 to 250 cm.';
    }
    if ($errors) {
        fail($errors);
    }

    // The table allows one record per user per day, so saving again today updates it.
    $stmt = $pdo->prepare(
        'INSERT INTO progress_logs (user_id, log_date, weight_kg, height_cm)
         VALUES (?, CURDATE(), ?, ?)
         ON DUPLICATE KEY UPDATE weight_kg = VALUES(weight_kg), height_cm = VALUES(height_cm)'
    );
    $stmt->execute([$userId, $weight, $height]);
}

$stmt = $pdo->prepare(
    'SELECT log_date, weight_kg, height_cm, bmi
     FROM progress_logs
     WHERE user_id = ?
     ORDER BY log_date DESC
     LIMIT 30'
);
$stmt->execute([$userId]);
ok(['progress' => $stmt->fetchAll()], $_SERVER['REQUEST_METHOD'] === 'POST' ? 201 : 200);
