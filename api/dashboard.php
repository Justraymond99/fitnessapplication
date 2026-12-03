<?php
// GET /api/dashboard.php -> the numbers the dashboard cards need for the logged-in user.
// Goals come from api/goals.php. Latest weight, BMI and history come from api/progress.php.
require __DIR__ . '/auth.php';
start_api(['GET']);
$userId = require_login();
$pdo = db();

// v_user_dashboard is an existing view that already counts a user's workouts.
$stmt = $pdo->prepare('SELECT total_workouts FROM v_user_dashboard WHERE user_id = ?');
$stmt->execute([$userId]);
$totalWorkouts = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COALESCE(SUM(duration_minutes), 0) FROM workouts WHERE user_id = ?');
$stmt->execute([$userId]);
$totalMinutes = (int) $stmt->fetchColumn();

// The five newest workouts.
$stmt = $pdo->prepare(
    'SELECT workout_name, duration_minutes, workout_date
     FROM v_workout_summary WHERE user_id = ?
     ORDER BY workout_date DESC, workout_id DESC LIMIT 5'
);
$stmt->execute([$userId]);
$recent = $stmt->fetchAll();

// Workouts from today and the 6 days before it. dashboard.js turns these into the weekly bars.
// Each one gets a category from its muscle group: Core -> core, Cardio -> cardio, everything
// else (Chest, Back, Legs, Arms, Shoulders) -> strength. The six Workouts page exercises use
// their built-in group; other exercises use the `exercises` table. Unknown names get null.
$stmt = $pdo->prepare(
    'SELECT w.workout_name, w.duration_minutes, e.muscle_group
     FROM workouts w
     LEFT JOIN exercises e ON e.exercise_name = w.workout_name
     WHERE w.user_id = ? AND w.workout_date >= CURDATE() - INTERVAL 6 DAY'
);
$stmt->execute([$userId]);
$bodyweight = bodyweight_exercises();
$week = [];
foreach ($stmt->fetchAll() as $row) {
    $group = $bodyweight[$row['workout_name']] ?? $row['muscle_group'];
    $week[] = [
        'workout_name'     => $row['workout_name'],
        'duration_minutes' => $row['duration_minutes'],
        'category'         => $group === null ? null : (['Core' => 'core', 'Cardio' => 'cardio'][$group] ?? 'strength'),
    ];
}

ok([
    'total_workouts'  => $totalWorkouts,
    'total_minutes'   => $totalMinutes,
    'recent_workouts' => $recent,
    'week_workouts'   => $week,
]);
