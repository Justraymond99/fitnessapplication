<?php
// Small end-to-end test for the backend. Run from the project folder:
//
//     php tests/run-tests.php
//
// If PHP says "could not find driver", run:  php -d extension=pdo_mysql tests/run-tests.php
//
// It starts the app on http://127.0.0.1:8080 and a FAKE OpenAI server on port 8081,
// so no real AI request (and no money) is ever used. It uses the database in api/config.php,
// so point that at a TEST database, not your real one. Each run creates its own users.

if (PHP_SAPI !== 'cli') {
    exit('Run this file from the command line, not from a browser.');
}

require __DIR__ . '/../api/db.php';

$root     = dirname(__DIR__);
$app      = 'http://127.0.0.1:8080';
$noAiApp  = 'http://127.0.0.1:8082'; // same app, but with no OpenAI key set
$failures = 0;
$checks   = 0;

function check(string $name, bool $passed, string $detail = ''): void
{
    global $failures, $checks;
    $checks++;
    echo ($passed ? '  PASS  ' : '  FAIL  ') . $name . ($passed || $detail === '' ? '' : "  -> $detail") . "\n";
    if (!$passed) {
        $failures++;
    }
}

function section(string $title): void
{
    echo "\n$title\n";
}

// ---- Start the servers ----
$phpArgs = [];
if (!str_contains((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -m'), 'pdo_mysql')) {
    $phpArgs = ['-d', 'extension=pdo_mysql'];
}
$nul     = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
$logFile = sys_get_temp_dir() . '/tf_test_server.log';
$servers = [];
function start_server(string $address, ?string $router, array $env): mixed
{
    global $phpArgs, $root, $nul, $logFile;
    $command = array_merge([PHP_BINARY], $phpArgs, ['-S', $address, '-t', $root], $router ? [$router] : []);
    return proc_open(
        $command,
        [['file', $nul, 'r'], ['file', $nul, 'w'], ['file', $logFile, 'a']],
        $pipes,
        $root,
        // Empty values make ai-coach.php fall back to the test config, so a developer's
        // OPENAI_API_KEY or OPENAI_BASE_URL can never reach the real service from tests.
        array_merge(getenv(), ['OPENAI_API_KEY' => '', 'OPENAI_BASE_URL' => ''], $env)
    );
}
// Each app server gets its own temporary config. Both point the AI base URL at the
// mock, so no test can reach the real OpenAI service, even by mistake.
$realConfig = require "$root/api/config.php";
$aiConfig   = sys_get_temp_dir() . '/tf_test_config_ai.php';
$noAiConfig = sys_get_temp_dir() . '/tf_test_config_noai.php';
$mockUrl    = 'http://127.0.0.1:8081/v1';
file_put_contents($aiConfig, '<?php return ' . var_export(array_merge($realConfig, ['openai_api_key' => 'test-key-123', 'openai_base_url' => $mockUrl]), true) . ';');
file_put_contents($noAiConfig, '<?php return ' . var_export(array_merge($realConfig, ['openai_api_key' => '', 'openai_base_url' => $mockUrl]), true) . ';');

// Safety stop: never run if a test config could reach the real OpenAI service.
foreach ([$aiConfig, $noAiConfig] as $file) {
    $check = require $file;
    if (!str_starts_with((string) $check['openai_base_url'], 'http://127.0.0.1:8081/')) {
        @unlink($aiConfig);
        @unlink($noAiConfig);
        exit("Stopped: a test config points at the real AI service. No requests were sent.\n");
    }
}

$servers[] = start_server('127.0.0.1:8080', null, ['TF_CONFIG_FILE' => $aiConfig]);
$servers[] = start_server('127.0.0.1:8081', "$root/tests/mock-openai.php", []);
$servers[] = start_server('127.0.0.1:8082', null, ['TF_CONFIG_FILE' => $noAiConfig]);
register_shutdown_function(function () use ($servers, $aiConfig, $noAiConfig) {
    foreach ($servers as $server) {
        proc_terminate($server);
    }
    @unlink($aiConfig);
    @unlink($noAiConfig);
});
foreach ([$app, 'http://127.0.0.1:8081', $noAiApp] as $url) {
    for ($i = 0; $i < 50 && @file_get_contents($url . '/index.html') === false && !str_contains($url, '8081'); $i++) {
        usleep(200000);
    }
}
usleep(500000);

// ---- A tiny browser: keeps cookies (the login session) and the CSRF token ----
class Client
{
    public string $csrf = '';
    private string $cookieFile;

    public function __construct(private string $base)
    {
        $this->cookieFile = tempnam(sys_get_temp_dir(), 'tfcookie');
        $this->get('/api/session.php');
        $this->csrf = $this->last['csrf_token'] ?? '';
    }

    public array $last = [];
    public int $status = 0;
    public string $raw = '';

    public function get(string $path): array
    {
        return $this->send('GET', $path, null, false);
    }

    public function send(string $method, string $path, ?array $body, bool $withCsrf = true): array
    {
        $headers = ['Content-Type: application/json'];
        if ($withCsrf) {
            $headers[] = 'X-CSRF-Token: ' . $this->csrf;
        }
        $curl = curl_init($this->base . $path);
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_POSTFIELDS     => $body === null ? null : json_encode($body),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_COOKIEJAR      => $this->cookieFile,
            CURLOPT_COOKIEFILE     => $this->cookieFile,
        ]);
        $this->raw    = (string) curl_exec($curl);
        $this->status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $this->last   = json_decode($this->raw, true) ?? [];
        return $this->last;
    }

    public function post(string $path, array $body, bool $withCsrf = true): array
    {
        return $this->send('POST', $path, $body, $withCsrf);
    }

    public function put(string $path, array $body): array
    {
        return $this->send('PUT', $path, $body);
    }

    public function sessionId(): string
    {
        preg_match('/PHPSESSID\s+(\S+)/', (string) file_get_contents($this->cookieFile), $m);
        return $m[1] ?? '';
    }

    public function copyCookies(): string
    {
        $copy = tempnam(sys_get_temp_dir(), 'tfcookie');
        copy($this->cookieFile, $copy);
        return $copy;
    }

    public function useCookies(string $file): void
    {
        $this->cookieFile = $file;
    }
}

$pdo    = db();
$suffix = bin2hex(random_bytes(4));

// The test users are removed when the script ends. Their workouts, goals and
// progress records go with them (the tables use ON DELETE CASCADE).
register_shutdown_function(function () use ($pdo, $suffix) {
    $pdo->prepare('DELETE FROM users WHERE email LIKE ?')->execute(["%.$suffix@example.com"]);
});
$emailA = "alice.$suffix@example.com";
$emailB = "bob.$suffix@example.com";
$nameA  = 'Alice Tester';
$passA  = 'Secret123pass';

// ================================================================
section('Private endpoints reject visitors who are not logged in');
$anon = new Client($app);
foreach (['workouts.php', 'goals.php', 'progress.php', 'dashboard.php'] as $endpoint) {
    $anon->get("/api/$endpoint");
    check("GET $endpoint -> 401", $anon->status === 401, "got {$anon->status}");
}
$anon->post('/api/workouts.php', ['workout_name' => 'Squats', 'duration_minutes' => 20]);
check('POST workouts -> 401', $anon->status === 401);
$anon->post('/api/ai-coach.php', []);
check('POST ai-coach -> 401', $anon->status === 401);

// ================================================================
section('CSRF protection');
$anon->post('/api/register.php', ['full_name' => $nameA, 'email' => $emailA, 'password' => $passA, 'confirm_password' => $passA], false);
check('POST without CSRF token -> 403', $anon->status === 403, "got {$anon->status}");
check('...and no account was created', (int) $pdo->query("SELECT COUNT(*) FROM users WHERE email = '$emailA'")->fetchColumn() === 0);

// ================================================================
section('Registration');
$bad = [
    'bad email'            => ['full_name' => $nameA, 'email' => 'not-an-email', 'password' => $passA, 'confirm_password' => $passA],
    'short password'       => ['full_name' => $nameA, 'email' => $emailA, 'password' => 'a1', 'confirm_password' => 'a1'],
    'password without digit' => ['full_name' => $nameA, 'email' => $emailA, 'password' => 'onlyletters', 'confirm_password' => 'onlyletters'],
    'passwords differ'     => ['full_name' => $nameA, 'email' => $emailA, 'password' => $passA, 'confirm_password' => 'Other123pass'],
    'empty name'           => ['full_name' => '', 'email' => $emailA, 'password' => $passA, 'confirm_password' => $passA],
    'name with HTML'       => ['full_name' => '<script>x</script>', 'email' => $emailA, 'password' => $passA, 'confirm_password' => $passA],
];
foreach ($bad as $label => $data) {
    $anon->post('/api/register.php', $data);
    check("rejects $label", $anon->status === 422 && !empty($anon->last['errors'][0]), "got {$anon->status}");
}
$anon->post('/api/register.php', ['full_name' => $nameA, 'email' => strtoupper($emailA), 'password' => $passA, 'confirm_password' => $passA]);
check('valid registration -> 201', $anon->status === 201, $anon->raw);
$row = $pdo->query("SELECT * FROM users WHERE email = '$emailA'")->fetch();
check('a users row was created', (bool) $row);
check('password is stored hashed (bcrypt), not as text', $row && $row['password_hash'] !== $passA && str_starts_with($row['password_hash'], '$2y$'));
check('stored hash verifies with password_verify', $row && password_verify($passA, $row['password_hash']));
$anon->post('/api/register.php', ['full_name' => 'Someone Else', 'email' => $emailA, 'password' => $passA, 'confirm_password' => $passA]);
check('duplicate email -> 409', $anon->status === 409, "got {$anon->status}");
check('still only one row for that email', (int) $pdo->query("SELECT COUNT(*) FROM users WHERE email = '$emailA'")->fetchColumn() === 1);

// ================================================================
section('Login and logout');
$alice = new Client($app);
$alice->post('/api/login.php', ['email' => $emailA, 'password' => 'WrongPass123']);
$wrongMessage = $alice->last['errors'][0] ?? '';
check('wrong password -> 401', $alice->status === 401);
$alice->post('/api/login.php', ['email' => "nobody.$suffix@example.com", 'password' => $passA]);
check('unknown email -> 401 with the same message', $alice->status === 401 && ($alice->last['errors'][0] ?? '') === $wrongMessage);
$alice->get('/api/workouts.php');
check('still not logged in after failed attempts', $alice->status === 401);

$sessionBefore = $alice->sessionId();
$alice->post('/api/login.php', ['email' => $emailA, 'password' => $passA]);
check('valid login -> 200', $alice->status === 200, $alice->raw);
check('session id changed after login', $sessionBefore !== '' && $alice->sessionId() !== $sessionBefore);
$alice->csrf = $alice->last['csrf_token'] ?? $alice->csrf;
$alice->get('/api/workouts.php');
check('logged-in user can open a private endpoint', $alice->status === 200);

// ================================================================
section('Workouts');
$alice->post('/api/workouts.php', ['workout_name' => 'Squats', 'duration_minutes' => 30, 'sets' => 3, 'reps' => 10]);
check('save workout with sets and reps -> 201', $alice->status === 201, $alice->raw);
$alice->post('/api/workouts.php', ['workout_name' => 'Plank', 'duration_minutes' => '15']);
check('save workout without sets -> 201', $alice->status === 201, $alice->raw);
$alice->get('/api/workouts.php');
$workouts = $alice->last['workouts'] ?? [];
check('history lists both workouts, newest first', count($workouts) === 2 && $workouts[0]['workout_name'] === 'Plank');
check('sets/reps summary comes from v_workout_summary', ($workouts[1]['total_sets'] ?? 0) == 3 && ($workouts[1]['total_reps'] ?? 0) == 30);
$setRows = (int) $pdo->query(
    "SELECT COUNT(*) FROM workout_sets s
     JOIN exercises e USING (exercise_id)
     JOIN workouts w USING (workout_id)
     JOIN users u USING (user_id)
     WHERE e.exercise_name = 'Squats' AND u.email = '$emailA'"
)->fetchColumn();
check('workout_sets rows were saved for the Squats exercise', $setRows === 3);
$invalidWorkouts = [
    'unknown workout name' => ['workout_name' => 'Hacking', 'duration_minutes' => 20],
    'duration 0'           => ['workout_name' => 'Squats', 'duration_minutes' => 0],
    'duration 601'         => ['workout_name' => 'Squats', 'duration_minutes' => 601],
    'duration text'        => ['workout_name' => 'Squats', 'duration_minutes' => 'abc'],
    'missing duration'     => ['workout_name' => 'Squats'],
    'sets without reps'    => ['workout_name' => 'Squats', 'duration_minutes' => 20, 'sets' => 3],
    'negative reps'        => ['workout_name' => 'Squats', 'duration_minutes' => 20, 'sets' => 3, 'reps' => -4],
];
foreach ($invalidWorkouts as $label => $data) {
    $alice->post('/api/workouts.php', $data);
    check("rejects $label", $alice->status === 422, "got {$alice->status}");
}
check('invalid workouts were not saved', count(($alice->get('/api/workouts.php'))['workouts']) === 2);

// ================================================================
section('Fitness goals');
$alice->post('/api/goals.php', ['goal_type' => 'strength', 'description' => 'Squat 50 kg for reps', 'target_weight_kg' => 70, 'target_date' => '2099-01-01']);
check('create goal -> 201', $alice->status === 201, $alice->raw);
$goalId = $alice->last['goal_id'] ?? 0;
$invalidGoals = [
    'unknown goal type' => ['goal_type' => 'fly', 'description' => 'x'],
    'empty description' => ['goal_type' => 'other', 'description' => '   '],
    'negative target weight' => ['goal_type' => 'weight_loss', 'description' => 'x', 'target_weight_kg' => -5],
    'impossible date'   => ['goal_type' => 'other', 'description' => 'x', 'target_date' => '2026-02-31'],
    'date in the past'  => ['goal_type' => 'other', 'description' => 'x', 'target_date' => '2000-01-01'],
    'date with a null byte' => ['goal_type' => 'other', 'description' => 'x', 'target_date' => "2099-01-01\0"],
    'date with a trailing newline' => ['goal_type' => 'other', 'description' => 'x', 'target_date' => "2099-01-01\n"],
];
foreach ($invalidGoals as $label => $data) {
    $alice->post('/api/goals.php', $data);
    check("rejects $label", $alice->status === 422, "got {$alice->status}");
}
$goals = $alice->get('/api/goals.php')['goals'] ?? [];
check('goal list has exactly the one valid goal, status active', count($goals) === 1 && $goals[0]['status'] === 'active');
$alice->put('/api/goals.php', ['goal_id' => $goalId, 'status' => 'completed']);
check('update goal status -> 200', $alice->status === 200, $alice->raw);
check('status is saved in the database', $pdo->query("SELECT status FROM fitness_goals WHERE goal_id = $goalId")->fetchColumn() === 'completed');
$alice->put('/api/goals.php', ['goal_id' => $goalId, 'status' => 'banana']);
check('rejects an invalid status', $alice->status === 422);
$alice->put('/api/goals.php', ['goal_id' => 999999, 'status' => 'completed']);
check('unknown goal id -> 404', $alice->status === 404);
$alice->post('/api/goals.php', ['goal_type' => 'consistency', 'description' => 'Work out 3 times a week']);
check('create a second (active) goal', $alice->status === 201);

// ================================================================
section('BMI and progress');
$alice->post('/api/progress.php', ['weight_kg' => 70, 'height_cm' => 175]);
check('save measurement -> 201', $alice->status === 201, $alice->raw);
check('BMI for 70 kg / 175 cm is 22.86 (database-calculated)', ($alice->last['progress'][0]['bmi'] ?? '') == '22.86', $alice->raw);
$alice->post('/api/progress.php', ['weight_kg' => '80.5', 'height_cm' => '180']);
check('saving again the same day updates that day, not a second row', count($alice->last['progress'] ?? []) === 1);
check('BMI recalculated for 80.5 kg / 180 cm = 24.85', ($alice->last['progress'][0]['bmi'] ?? '') == '24.85', $alice->raw);
$alice->post('/api/progress.php', ['weight_kg' => 70, 'height_cm' => 175]);
foreach (['weight 0' => [0, 175], 'negative weight' => [-70, 175], 'weight text' => ['abc', 175], 'height 0' => [70, 0], 'missing height' => [70, null], 'tiny height' => [70, 3]] as $label => [$w, $h]) {
    $alice->post('/api/progress.php', ['weight_kg' => $w, 'height_cm' => $h]);
    check("rejects $label", $alice->status === 422, "got {$alice->status}");
}
// Add an older record directly so we can see history ordering.
$aliceId = (int) $pdo->query("SELECT user_id FROM users WHERE email = '$emailA'")->fetchColumn();
$pdo->exec("INSERT INTO progress_logs (user_id, log_date, weight_kg, height_cm) VALUES ($aliceId, '2020-01-01', 60, 160)");
$history = $alice->get('/api/progress.php')['progress'] ?? [];
check('history is newest first and includes older records', count($history) === 2 && $history[1]['log_date'] === '2020-01-01' && $history[1]['bmi'] == '23.44');

// ================================================================
section('Dashboard');
$dash = $alice->get('/api/dashboard.php');
check('total workouts = 2', ($dash['total_workouts'] ?? null) === 2);
check('total minutes = 45', ($dash['total_minutes'] ?? null) === 45);
check('recent workouts and this week list both workouts', count($dash['recent_workouts'] ?? []) === 2 && count($dash['week_workouts'] ?? []) === 2);
$pdo->exec("INSERT INTO workouts (user_id, workout_date, workout_name, duration_minutes) VALUES ($aliceId, NOW() - INTERVAL 10 DAY, 'Lunges', 40)");
$dash = $alice->get('/api/dashboard.php');
check('a 10-day-old workout counts in totals but not in the weekly list', $dash['total_minutes'] === 85 && count($dash['week_workouts']) === 2);

// ================================================================
section('Persistence after a refresh (a brand new browser logs in again)');
$again = new Client($app);
$again->post('/api/login.php', ['email' => $emailA, 'password' => $passA]);
$again->csrf = $again->last['csrf_token'] ?? '';
check('workouts are still there', count($again->get('/api/workouts.php')['workouts'] ?? []) === 3);
check('goals are still there', count($again->get('/api/goals.php')['goals'] ?? []) === 2);

// ================================================================
section('Users cannot see or change each other\'s data');
$bob = new Client($app);
$bob->post('/api/register.php', ['full_name' => 'Bob Tester', 'email' => $emailB, 'password' => 'Bobpass123', 'confirm_password' => 'Bobpass123']);
$bob->post('/api/login.php', ['email' => $emailB, 'password' => 'Bobpass123']);
$bob->csrf = $bob->last['csrf_token'] ?? '';
check('Bob sees no workouts', ($bob->get('/api/workouts.php')['workouts'] ?? null) === []);
check('Bob sees no goals', ($bob->get('/api/goals.php')['goals'] ?? null) === []);
check('Bob sees no progress', ($bob->get('/api/progress.php')['progress'] ?? null) === []);
$bobDash = $bob->get('/api/dashboard.php');
check('Bob\'s dashboard is empty', $bobDash['total_workouts'] === 0 && $bobDash['total_minutes'] === 0 && $bobDash['recent_workouts'] === []);
$bob->put('/api/goals.php', ['goal_id' => $goalId, 'status' => 'cancelled']);
check('Bob cannot change Alice\'s goal (404)', $bob->status === 404);
check('Alice\'s goal is unchanged', $pdo->query("SELECT status FROM fitness_goals WHERE goal_id = $goalId")->fetchColumn() === 'completed');
$bob->post('/api/workouts.php', ['workout_name' => 'Crunches', 'duration_minutes' => 10, 'user_id' => $aliceId]);
$owner = (int) $pdo->query('SELECT user_id FROM workouts WHERE workout_id = ' . (int) $bob->last['workout_id'])->fetchColumn();
check('a user_id sent by the browser is ignored (saved to Bob)', $owner !== $aliceId);

// ================================================================
section('Login throttling (repeated wrong passwords)');
$emailC = "carol.$suffix@example.com";
$passC  = 'Carolpass123';
$carol  = new Client($app);
$carol->post('/api/register.php', ['full_name' => 'Carol Tester', 'email' => $emailC, 'password' => $passC, 'confirm_password' => $passC]);
$codes = [];
for ($i = 1; $i <= 5; $i++) {
    $carol->post('/api/login.php', ['email' => $emailC, 'password' => "Wrongpass$i"]);
    $codes[] = $carol->status;
}
check('the first 5 wrong passwords get the normal 401', $codes === [401, 401, 401, 401, 401], implode(',', $codes));
$carol->post('/api/login.php', ['email' => $emailC, 'password' => 'Wrongpass6']);
check('the 6th attempt is blocked -> 429 with a plain message', $carol->status === 429 && str_contains($carol->last['errors'][0] ?? '', 'Too many'), "got {$carol->status}");
$carol->post('/api/login.php', ['email' => $emailC, 'password' => $passC]);
check('even the correct password is refused while blocked', $carol->status === 429, "got {$carol->status}");
$carol->get('/api/workouts.php');
check('...and that browser is not logged in', $carol->status === 401);
$fresh = new Client($app); // a brand-new session, like an attacker who drops the cookie
$fresh->post('/api/login.php', ['email' => strtoupper($emailC), 'password' => $passC]);
check('a new session is still blocked (the limit is not kept in the session)', $fresh->status === 429, "got {$fresh->status}");
$bobAgain = new Client($app);
$bobAgain->post('/api/login.php', ['email' => $emailB, 'password' => 'Bobpass123']);
check('another account is not affected', $bobAgain->status === 200, "got {$bobAgain->status}");
$ghost  = "ghost.$suffix@example.com";
$prober = new Client($app);
$codes  = [];
for ($i = 1; $i <= 6; $i++) {
    $prober->post('/api/login.php', ['email' => $ghost, 'password' => "Wrongpass$i"]);
    $codes[] = $prober->status;
}
check('unknown emails are limited the same way (nothing is revealed)', $codes === [401, 401, 401, 401, 401, 429], implode(',', $codes));
// Pretend the failures happened 20 minutes ago. (The app keeps them in this temp file: email hash => timestamps.)
$throttleFile = sys_get_temp_dir() . '/tf_tracker_login.json';
$throttle = json_decode((string) file_get_contents($throttleFile), true) ?: [];
$carolKey = hash('sha256', $emailC);
check('failed attempts are kept in a temp file, not in the database or session', isset($throttle[$carolKey]) && count($throttle[$carolKey]) === 5);
$throttle[$carolKey] = array_map(fn($t) => $t - 1200, $throttle[$carolKey]);
file_put_contents($throttleFile, json_encode($throttle));
$fresh->post('/api/login.php', ['email' => $emailC, 'password' => $passC]);
check('after the wait, the correct password works again -> 200', $fresh->status === 200, "got {$fresh->status}");
$fresh->csrf = $fresh->last['csrf_token'] ?? $fresh->csrf; // a login gives the browser a new token
$codes = [];
for ($i = 1; $i <= 4; $i++) {
    $fresh->post('/api/login.php', ['email' => $emailC, 'password' => "Wrongagain$i"]);
    $codes[] = $fresh->status;
}
$carol->post('/api/login.php', ['email' => $emailC, 'password' => $passC]);
$afterSuccess = $carol->status;
$carol->csrf  = $carol->last['csrf_token'] ?? $carol->csrf;
for ($i = 1; $i <= 4; $i++) {
    $carol->post('/api/login.php', ['email' => $emailC, 'password' => "Wrongmore$i"]);
    $codes[] = $carol->status;
}
check('a successful login resets the counter (4 + success + 4 more wrong are never blocked)', $afterSuccess === 200 && $codes === [401, 401, 401, 401, 401, 401, 401, 401], "$afterSuccess " . implode(',', $codes));

// ================================================================
section('Weekly progress categories cover every supported exercise');
$expectedCategories = [
    'Push-Ups' => 'strength', 'Squats' => 'strength', 'Lunges' => 'strength',
    'Jumping Jacks' => 'cardio', 'Plank' => 'core', 'Crunches' => 'core',
    'Bench Press' => 'strength', 'Lat Pulldown' => 'strength', 'Bicep Curl' => 'strength',
];
foreach (array_keys($expectedCategories) as $exercise) {
    $carol->post('/api/workouts.php', ['workout_name' => $exercise, 'duration_minutes' => 10]);
}
$categories = [];
foreach ($carol->get('/api/dashboard.php')['week_workouts'] ?? [] as $row) {
    $categories[$row['workout_name']] = $row['category'] ?? null;
}
ksort($categories);
ksort($expectedCategories);
check('each workout this week has its category (the six site exercises and the database ones)', $categories === $expectedCategories, json_encode($categories));

// ================================================================
section('AI Fitness Assistant (fake OpenAI server, no real calls)');
// Start the request counters at zero for the two test users (the files live in the temp folder).
$bobId = (int) $pdo->query("SELECT user_id FROM users WHERE email = '$emailB'")->fetchColumn();
foreach ([$aliceId, $bobId] as $testUserId) {
    @unlink(sys_get_temp_dir() . "/tf_tracker_ai_$testUserId.json");
}
$alice->get('/api/ai-coach.php');
check('GET is not allowed (needs an explicit POST)', $alice->status === 405);
$alice->post('/api/ai-coach.php', []);
check('recommendation request -> 200', $alice->status === 200, $alice->raw);
$tip = $alice->last['recommendation'] ?? [];
check('reply has focus, exactly 3 exercises and a tip', !empty($tip['focus']) && count($tip['exercises'] ?? []) === 3 && !empty($tip['tip']));
$sent = (string) file_get_contents(sys_get_temp_dir() . '/tf_mock_last_request.json');
check('request to the AI service had the fitness data (goal, BMI, workouts)', str_contains($sent, 'Work out 3 times a week') && str_contains($sent, '22.86') && str_contains($sent, 'Squats'));
check('request did NOT contain email, name, password or user id', !str_contains($sent, 'example.com') && !str_contains($sent, 'Alice') && !str_contains($sent, $passA) && !str_contains($sent, 'user_id'));
check('the API key is sent as a header only, never in the page or reply', !str_contains($alice->raw, 'test-key-123'));
$alice->post('/api/goals.php', ['goal_type' => 'other', 'description' => 'FAIL_500']);
$alice->post('/api/ai-coach.php', []);
check('AI service error -> 502 with a friendly message', $alice->status === 502 && str_contains($alice->last['errors'][0] ?? '', 'unavailable'), $alice->raw);
check('...and the message hides technical details', !str_contains($alice->raw, 'mock failure'));
check('...and the dashboard still works', $alice->get('/api/dashboard.php') && $alice->status === 200);
$pdo->exec("UPDATE fitness_goals SET description = 'BAD_JSON' WHERE description = 'FAIL_500' AND user_id = $aliceId");
$alice->post('/api/ai-coach.php', []);
check('unusable AI answer -> 502', $alice->status === 502);
// Requests so far: 1 ok + 1 service error + 1 bad answer = 3. Two more reach the limit of 5.
$alice->post('/api/ai-coach.php', []);
$alice->post('/api/ai-coach.php', []);
check('requests 4 and 5 are still allowed', $alice->status === 502);
$alice->post('/api/ai-coach.php', []);
check('request limit: the 6th request within the hour -> 429', $alice->status === 429, "got {$alice->status}");
// If the request counter cannot be saved, the app must refuse (fail closed) and never call the AI service.
$quotaFile = sys_get_temp_dir() . "/tf_tracker_ai_$bobId.json";
$mockLog   = sys_get_temp_dir() . '/tf_mock_last_request.json';
@unlink($quotaFile);
mkdir($quotaFile); // a folder where the file should be, so the app cannot open it
@unlink($mockLog);
$bob->post('/api/ai-coach.php', []);
check('counter cannot be saved -> 503 with a friendly message', $bob->status === 503 && str_contains($bob->last['errors'][0] ?? '', 'unavailable'), "got {$bob->status}");
check('...and nothing was sent to the AI service', !is_file($mockLog));
rmdir($quotaFile);
$bob->post('/api/ai-coach.php', []);
check('once the counter can be saved again, requests work', $bob->status === 200, "got {$bob->status}");
$quotaTimes = json_decode((string) file_get_contents($quotaFile), true);
check('...and that request was counted (1 saved timestamp)', is_array($quotaTimes) && count($quotaTimes) === 1);

$noAi = new Client($noAiApp);
$noAi->post('/api/login.php', ['email' => $emailB, 'password' => 'Bobpass123']);
$noAi->csrf = $noAi->last['csrf_token'] ?? '';
$noAi->post('/api/ai-coach.php', []);
check('no API key configured -> 503 with a clear message', $noAi->status === 503 && str_contains($noAi->last['errors'][0] ?? '', 'not set up'), $noAi->raw);
$noAi->get('/api/dashboard.php');
check('...and the rest of the app still works without AI', $noAi->status === 200);

// ================================================================
section('Logout');
$oldCookies = $alice->copyCookies();
$alice->post('/api/logout.php', []);
check('logout -> 200', $alice->status === 200);
$alice->get('/api/workouts.php');
check('after logout, private endpoints reject the user again', $alice->status === 401);
$alice->useCookies($oldCookies);
$alice->get('/api/workouts.php');
check('the old session cookie no longer works', $alice->status === 401);

// ================================================================
section('Secrets and existing pages');
$leak = new Client($app);
$leak->get('/api/config.php');
check('api/config.php returns nothing to the browser', trim($leak->raw) === '' || !str_contains($leak->raw, 'db_pass'));
$exposed = false;
foreach (array_merge(glob("$root/*.html"), glob("$root/js/*.js")) as $file) {
    $text = (string) file_get_contents($file);
    $exposed = $exposed || str_contains($text, 'test-key-123') || str_contains($text, 'OPENAI_API_KEY') || preg_match('/sk-[A-Za-z0-9]{10,}/', $text);
}
check('no API key or key name appears in any HTML/JS file', !$exposed);
foreach (['index', 'workouts', 'log-workout', 'login', 'register', 'dashboard'] as $page) {
    $leak->get("/$page.html");
    check("$page.html loads", $leak->status === 200 && str_contains($leak->raw, 'TF.Tracker'), "got {$leak->status}");
}

echo "\n$checks checks, $failures failed.\n";
if ($failures > 0) {
    echo "Server log: $logFile\n";
}
exit($failures > 0 ? 1 : 0);
