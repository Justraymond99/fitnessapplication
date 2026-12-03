# TF.Tracker

A college fitness website. HTML, CSS and JavaScript in the browser. Plain PHP, PDO and MySQL/MariaDB on the server. The page scripts talk to the PHP files in `api/`, and PHP sessions keep users logged in.

## Fastest Windows/XAMPP demo (default installation)

1. Install XAMPP if needed, then open its Control Panel and **Start MySQL**.
2. Download this complete repository / check out the `backend-completion` branch.
3. Double-click **`start-demo.bat`** in the project folder.
4. The helper creates **`api/config.php`** from the local example, creates and imports **`fitness_website`** only when its database is empty, starts the PHP development server and opens the site in your browser.

It does **not** overwrite an existing database or configuration file. It assumes the default XAMPP folder (`C:\\xampp`) and default MySQL account (`root`, empty password). If those have been customized, use the manual steps below instead. The PHP server runs locally on port 8000; the script prints its process ID so you can stop it. No production hosting is configured.

**AI is optional:** Create your own private API key at https://platform.openai.com/api-keys and set `openai_api_key` in your ignored local `api/config.php`, or set `OPENAI_API_KEY` before starting the launcher. Never commit your key or send it to a classmate. The regular fitness features work without it. Automated tests use a mock provider and incur no API charges.

## Set up on your computer

You need PHP 8.1 or newer with the `pdo_mysql` and `curl` extensions, and MySQL or MariaDB. XAMPP has all of these. `curl` is used by the AI Fitness Assistant and by the tests. If your PHP lacks it, remove the `;` before `extension=curl` in `php.ini`.

1. Start MySQL (in XAMPP, start the **MySQL** module).
2. Create the database and import the schema. In phpMyAdmin, click **New**, name it `fitness_website`, choose `utf8mb4_unicode_ci`, then open it, click **Import**, and pick `fitness_website.sql`. Or run these commands from the project folder:

   ```
   mysql -u root -e "CREATE DATABASE fitness_website CHARACTER SET utf8mb4"
   mysql -u root fitness_website < fitness_website.sql
   ```

3. Copy `api/config.example.php` to `api/config.php`. Set the database user and password. XAMPP uses user `root` and an empty password. Git ignores `api/config.php`, so your passwords stay on your computer.
4. Serve the folder. Choose one:
   - XAMPP: copy the project folder to `C:\xampp\htdocs\fitnessapplication`, start **Apache**, and open `http://localhost/fitnessapplication/`.
   - PHP's built-in server: run `php -S localhost:8000` in the project folder and open `http://localhost:8000/`. If PHP says "could not find driver", run `php -d extension=pdo_mysql -S localhost:8000` instead, or remove the `;` before `extension=pdo_mysql` in `php.ini`.
5. Open **Login**, choose **Register**, create an account, then log in.

Do not open the `.html` files by double-clicking them. The PHP files only run through a server.

## Turn on the AI Fitness Assistant (optional)

The dashboard works without it. Without a key, the AI button shows "not set up on this server yet".

1. Create an API key in your OpenAI account. Keep it secret.
2. Set the key on the server. Choose one:
   - Set the environment variable `OPENAI_API_KEY` before you start PHP. In PowerShell, run `$env:OPENAI_API_KEY="sk-..."` and then start `php -S`.
   - Or put the key in `openai_api_key` in `api/config.php`.
3. Optional: change `openai_model` in `api/config.php`. The default is `gpt-6-luna`, the cheapest current OpenAI model at the time of writing. If you pick a model that rejects `reasoning_effort` (for example `gpt-4o-mini`), set `openai_reasoning_effort` to an empty string.

Each user can make 5 AI requests per hour (`ai_requests_per_hour`). Each click sends the user's goal text, recent workout names and minutes, minutes this week, and latest BMI to OpenAI. It never sends the name, email, password, or user ID.

## Run the tests

The tests use the database in `api/config.php`. Point it at a test database, not your real one. The tests create three users and delete them when they finish. They start their own PHP servers on ports 8080 to 8082 and a fake OpenAI server, so they never call OpenAI or cost money.

```
php tests/run-tests.php
```

If you see "could not find driver", run `php -d extension=pdo_mysql tests/run-tests.php`. If you see "Call to undefined function curl_init()", enable the `curl` extension as described above.

## Files

| Path | What it does |
|---|---|
| `*.html`, `css/`, `js/` | The pages and their scripts. `js/api.js` is the shared helper that calls the backend. |
| `api/db.php` | Reads `config.php` and opens the PDO connection. |
| `api/auth.php` | Shared helpers: JSON replies, sessions, login check, CSRF check, input checkers. |
| `api/register.php`, `login.php`, `logout.php`, `session.php` | Accounts and sessions. |
| `api/workouts.php`, `goals.php`, `progress.php`, `dashboard.php` | Saving and reading the user's data. |
| `api/ai-coach.php` | The AI Fitness Assistant. |
| `fitness_website.sql` | The database schema (unchanged). |
| `tests/` | The test script and the fake OpenAI server. |
| `logs/` | Local server logs. Git ignores this folder. |

## How the Phase III ERD maps to the SQL

The SQL file is the source of truth. It covers everything in the ERD and adds a few columns.

| ERD | SQL | Note |
|---|---|---|
| `USERS.username` | `users.full_name` | The register form asks for a full name. |
| `FITNESS_GOALS.target_value` | `fitness_goals.target_weight_kg` | The SQL adds `description`, `start_date` and `status`. |
| `WORKOUTS` | `workouts` | The SQL stores a date and time. |
| `EXERCISES` (with sets and repetitions) | `exercises` + `workout_sets` | One `workout_sets` row per set. |
| `PROGRESS_RECORDS.height_m`, `bmi` | `progress_logs.height_cm`, generated `bmi` | Height is in centimeters. The database calculates BMI. |

The tables `workout_routines`, `routine_exercises` and `user_profiles` are not used by the site yet.

## Verification results (December 3, 2026)

| Check | Result |
|---|---|
| Mocked tests (`php tests/run-tests.php`) | 117 of 117 checks passed (the original 100 plus 17 for the review fixes below). The tests never call OpenAI. They also passed with `OPENAI_API_KEY` and `OPENAI_BASE_URL` set to bad values, which the test servers ignore. |
| Clean launcher setup (`start-demo.ps1`, simulated XAMPP folder, empty database) | Passed after fixing a PowerShell quoting bug in the PHP extension check. The schema imported, the server started, and the AI button returned 503 with no key. |
| Launcher on an existing database missing a view | Stops with "Existing SQL schema is incomplete (v_latest_progress)" and starts no server. With all views present it starts normally. |
| Double click on Save Workout (browser) | One workout saved. Before the fix, the same test saved two. A failed save can be retried. |
| Weekly progress bars (browser) | A Bench Press workout counts toward Strength. Jumping Jacks count toward Cardio and Plank toward Core. |
| Model access (`gpt-6-luna`) | Available (HTTP 200 from the models endpoint). |
| Live OpenAI request (one click, authorized) | Passed. The focus, three exercises and a tip displayed. The request took about 4.5 seconds and returned HTTP 200. |
| Logout with a stale CSRF token | Passed. Logout returns to `login.html`, the server session ends, and private endpoints return 401. |
| Data after restarting the server | Passed. The goal, BMI and workout were still there. |
| Key exposure | Passed. `api/config.php` is git-ignored and not in git history. Requesting `api/config.php` returns an empty body. No key appears in the HTML, JS, README or PR. |

Two earlier live attempts failed with the generic "unavailable" message. Their cause was not captured at the time, so it is not confirmed. When an AI request fails, the server logs the provider's error type and message to PHP's error log, never the key. To keep that log in a file, start PHP with `php -d log_errors=1 -d error_log=logs/php-errors.log -S localhost:8000`; `logs/` is git-ignored. The next request succeeded and logged no provider error.

## Limits

- BMI is a general screening number, not a medical diagnosis.
- One progress record is kept per user per day. Saving again on the same day updates that record.
- The AI request limit counts requests in a temp file on the server. It resets if the server's temp folder is cleared.
- After 5 wrong passwords for the same email, logins for that email are refused for up to 15 minutes. The count is kept in a temp file (like the AI limit), so it also applies to a browser that drops its session cookie. It is per email, not per computer.
- Tested on MariaDB 10.4.32 and PHP 8.3. Other versions are untested.
