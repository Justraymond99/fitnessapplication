<?php
// A fake OpenAI server for tests, so no real (paid) API calls are made.
// It saves the last request it received to a temp file so the tests can check what was sent.
// If the goal text in the request contains FAIL_500 or BAD_JSON, it misbehaves on purpose.

if (PHP_SAPI === 'cli') {
    exit('Only run this through tests/run-tests.php.');
}
// Only answer requests from this computer.
if (($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1') {
    http_response_code(403);
    exit;
}

$request = file_get_contents('php://input');
file_put_contents(sys_get_temp_dir() . '/tf_mock_last_request.json', $request);
header('Content-Type: application/json');

if (str_contains($request, 'FAIL_500')) {
    http_response_code(500);
    echo '{"error":{"message":"mock failure"}}';
    exit;
}

$content = str_contains($request, 'BAD_JSON')
    ? 'this is not json'
    : json_encode([
        'focus'     => 'Build a steady full-body routine <b>safely</b>',
        'exercises' => ['Bodyweight squats 3x10', 'Incline push-ups 3x8', 'Plank 3x20 seconds'],
        'tip'       => 'Sleep 7-9 hours and rest at least one day this week.',
    ]);

echo json_encode(['choices' => [['message' => ['role' => 'assistant', 'content' => $content]]]]);
