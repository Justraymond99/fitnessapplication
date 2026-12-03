<?php
// GET  /api/workouts.php  -> the logged-in user's workout history
// POST /api/workouts.php  -> save a workout
//
// POST body: { "workout_name": "Squats", "duration_minutes": 30,
//              "sets": 3, "reps": 10 }          (sets and reps are optional, but come as a pair)
//
// Phase III ERD: a workout has exercise entries with sets and repetitions.
// In the SQL that is: workouts -> workout_sets -> exercises. When sets/reps are given we
// save one workout_sets row per set, using the exercise that matches the workout name.
require __DIR__ . '/auth.php';
start_api(['GET', 'POST']);
$userId = require_login();
$pdo = db();

// The exercises on the Workouts page. If one is missing from the `exercises` table
// it is added the first time it is used (muscle_group is required by the table).
$bodyweightExercises = [
    'Push-Ups'      => 'Chest',
    'Squats'        => 'Legs',
    'Plank'         => 'Core',
    'Jumping Jacks' => 'Cardio',
    'Lunges'        => 'Legs',
    'Crunches'      => 'Core',
];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // v_workout_summary is an existing view: workouts joined with their total sets and reps.
    $stmt = $pdo->prepare(
        'SELECT workout_id, workout_date, workout_name, duration_minutes, total_sets, total_reps
         FROM v_workout_summary
         WHERE user_id = ?
         ORDER BY workout_date DESC, workout_id DESC
         LIMIT 100'
    );
    $stmt->execute([$userId]);
    ok(['workouts' => $stmt->fetchAll()]);
}

// ---- POST: check everything first ----
$body    = read_json();
$name    = trim((string) ($body['workout_name'] ?? ''));
$minutes = to_int($body['duration_minutes'] ?? null, 1, 600);
$sets    = $body['sets'] ?? null;
$reps    = $body['reps'] ?? null;
$hasSets = ($sets !== null && $sets !== '') || ($reps !== null && $reps !== '');
$errors  = [];

// A valid name is an exercise already in the table, or one from the Workouts page.
$stmt = $pdo->prepare('SELECT exercise_id FROM exercises WHERE exercise_name = ?');
$stmt->execute([$name]);
$exerciseId = $stmt->fetchColumn();
if ($exerciseId === false && !isset($bodyweightExercises[$name])) {
    $errors[] = 'Choose a workout from the list.';
}
if ($minutes === null) {
    $errors[] = 'Duration must be a whole number from 1 to 600 minutes.';
}
if ($hasSets) {
    $sets = to_int($sets, 1, 50);
    $reps = to_int($reps, 1, 1000);
    if ($sets === null || $reps === null) {
        $errors[] = 'Sets (1-50) and reps (1-1000) must both be whole numbers.';
    }
}
if ($errors) {
    fail($errors);
}

// ---- Save the workout and its sets together, or not at all ----
$pdo->beginTransaction();
try {
    if ($exerciseId === false && $hasSets) {
        // If another user added the same exercise a moment ago, reuse its id instead of failing.
        $stmt = $pdo->prepare(
            'INSERT INTO exercises (exercise_name, muscle_group) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE exercise_id = LAST_INSERT_ID(exercise_id)'
        );
        $stmt->execute([$name, $bodyweightExercises[$name]]);
        $exerciseId = $pdo->lastInsertId();
    }

    $stmt = $pdo->prepare('INSERT INTO workouts (user_id, workout_name, duration_minutes) VALUES (?, ?, ?)');
    $stmt->execute([$userId, $name, $minutes]);
    $workoutId = (int) $pdo->lastInsertId();

    if ($hasSets) {
        $stmt = $pdo->prepare('INSERT INTO workout_sets (workout_id, exercise_id, set_number, reps) VALUES (?, ?, ?, ?)');
        for ($setNumber = 1; $setNumber <= $sets; $setNumber++) {
            $stmt->execute([$workoutId, $exerciseId, $setNumber, $reps]);
        }
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}

ok(['workout_id' => $workoutId], 201);
