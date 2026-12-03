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
$stmt = $pdo->prepare(
    'SELECT workout_name, duration_minutes
     FROM workouts
     WHERE user_id = ? AND workout_date >= CURDATE() - INTERVAL 6 DAY'
);
$stmt->execute([$userId]);
$week = $stmt->fetchAll();

ok([
    'total_workouts'  => $totalWorkouts,
    'total_minutes'   => $totalMinutes,
    'recent_workouts' => $recent,
    'week_workouts'   => $week,
]);
