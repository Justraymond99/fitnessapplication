@echo off
rem Starts TF.Tracker at http://localhost:8000 with PHP's built-in web server.
rem Before you run it: start MySQL in XAMPP and copy api\config.example.php to api\config.php.

cd /d "%~dp0"

if not exist "api\config.php" (
  echo api\config.php is missing.
  echo Copy api\config.example.php to api\config.php, then fill in your database password.
  pause
  exit /b 1
)

set "PHP=php"
where php >nul 2>nul
if errorlevel 1 set "PHP=C:\xampp\php\php.exe"
if not exist "%PHP%" (
  echo PHP was not found. Install PHP, add it to PATH, or install XAMPP at C:\xampp.
  pause
  exit /b 1
)

echo Starting TF.Tracker at http://localhost:8000
echo Keep this window open. Press Ctrl+C to stop.
start "" "http://localhost:8000/login.html"
"%PHP%" -d extension=pdo_mysql -S localhost:8000
