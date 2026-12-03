<?php
// GET  /api/goals.php  -> the logged-in user's goals
// POST /api/goals.php  -> create a goal
//      { "goal_type": "strength", "description": "Squat my bodyweight",
//        "target_weight_kg": 70 (optional), "target_date": "2027-03-01" (optional) }
// PUT  /api/goals.php  -> change a goal's status
//      { "goal_id": 4, "status": "completed" }   (active | completed | cancelled)
require __DIR__ . '/auth.php';
start_api(['GET', 'POST', 'PUT']);
$userId = require_login();
$pdo = db();

$goalTypes = ['weight_loss', 'weight_gain', 'maintenance', 'strength', 'consistency', 'other'];
$statuses  = ['active', 'completed', 'cancelled'];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $pdo->prepare(
        "SELECT goal_id, goal_type, description, target_weight_kg, start_date, target_date, status
         FROM fitness_goals
         WHERE user_id = ?
         ORDER BY status = 'active' DESC, goal_id DESC"
    );
    $stmt->execute([$userId]);
    ok(['goals' => $stmt->fetchAll()]);
}

$body = read_json();

if ($_SERVER['REQUEST_METHOD'] === 'PUT') {
    $goalId = to_int($body['goal_id'] ?? null, 1, 4294967295);
    $status = $body['status'] ?? null;
    if ($goalId === null || !in_array($status, $statuses, true)) {
        fail('Choose a goal and a valid status.');
    }
    // "AND user_id = ?" means you can only change your own goals.
    $stmt = $pdo->prepare('UPDATE fitness_goals SET status = ? WHERE goal_id = ? AND user_id = ?');
    $stmt->execute([$status, $goalId, $userId]);

    $stmt = $pdo->prepare('SELECT 1 FROM fitness_goals WHERE goal_id = ? AND user_id = ?');
    $stmt->execute([$goalId, $userId]);
    if (!$stmt->fetchColumn()) {
        fail('Goal not found.', 404);
    }
    ok();
}

// ---- POST: create a goal ----
$type        = $body['goal_type'] ?? null;
$description = trim((string) ($body['description'] ?? ''));
$targetKg    = $body['target_weight_kg'] ?? null;
$targetDate  = $body['target_date'] ?? null;
$errors      = [];

if (!in_array($type, $goalTypes, true)) {
    $errors[] = 'Choose a goal type.';
}
if (!preg_match('/^.{1,255}$/su', $description)) {
    $errors[] = 'Describe your goal in 1 to 255 characters.';
}
if ($targetKg === null || $targetKg === '') {
    $targetKg = null;
} else {
    $targetKg = to_number($targetKg, 20, 500);
    if ($targetKg === null) {
        $errors[] = 'Target weight must be between 20 and 500 kg.';
    }
}
if ($targetDate === null || $targetDate === '') {
    $targetDate = null;
} elseif (to_date($targetDate) === null) {
    $errors[] = 'Target date must be a real date.';
} else {
    // Let the database compare with today, so we do not depend on PHP's time zone.
    $check = $pdo->prepare('SELECT ? >= CURDATE()');
    $check->execute([$targetDate]);
    if (!$check->fetchColumn()) {
        $errors[] = 'Target date cannot be in the past.';
    }
}
if ($errors) {
    fail($errors);
}

$stmt = $pdo->prepare(
    'INSERT INTO fitness_goals (user_id, goal_type, description, target_weight_kg, start_date, target_date)
     VALUES (?, ?, ?, ?, CURDATE(), ?)'
);
$stmt->execute([$userId, $type, $description, $targetKg, $targetDate]);

ok(['goal_id' => (int) $pdo->lastInsertId()], 201);
