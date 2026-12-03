# TF.Tracker local demo launcher for a default Windows XAMPP installation.
# This intentionally never deletes or overwrites an existing database.
param([string]$XamppPath = "C:\xampp")
$ErrorActionPreference = "Stop"

function Stop-Demo([string]$message) {
    Write-Host ""
    Write-Host "Setup stopped: $message" -ForegroundColor Red
    exit 1
}

$project = Split-Path -Parent $MyInvocation.MyCommand.Path
$php = Join-Path $XamppPath "php\php.exe"
$mysql = Join-Path $XamppPath "mysql\bin\mysql.exe"
$schema = Join-Path $project "fitness_website.sql"
$config = Join-Path $project "api\config.php"
$example = Join-Path $project "api\config.example.php"

Write-Host "TF.Tracker - class project local setup" -ForegroundColor Cyan
if (!(Test-Path $php) -or !(Test-Path $mysql)) {
    Stop-Demo "XAMPP was not found at $XamppPath. Install XAMPP or run this script with -XamppPath 'C:\your\xampp'."
}
if (!(Test-Path $schema) -or !(Test-Path $example)) {
    Stop-Demo "Missing fitness_website.sql or api/config.example.php. Run this file from the complete repository."
}
if (!(Test-Path $config)) {
    Copy-Item $example $config
    Write-Host "Created local api/config.php (not committed to GitHub)."
} else {
    Write-Host "Using existing api/config.php; left it unchanged."
}

& $php -r "exit(extension_loaded('pdo_mysql') && extension_loaded('curl') ? 0 : 1);"
if ($LASTEXITCODE -ne 0) {
    Stop-Demo "XAMPP PHP needs pdo_mysql and curl enabled in php.ini."
}

# The default XAMPP installation uses root with no password. For a custom
# database password, follow README.md instead of putting a password here.
$mysqlArgs = @("-h", "127.0.0.1", "-u", "root", "-N", "-B")
& $mysql @mysqlArgs -e "SELECT 1;" 2>$null | Out-Null
if ($LASTEXITCODE -ne 0) {
    Stop-Demo "Cannot connect to MySQL as root with an empty password. Start MySQL in the XAMPP Control Panel, or use the README manual setup for customized credentials."
}

& $mysql @mysqlArgs -e "CREATE DATABASE IF NOT EXISTS fitness_website CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" | Out-Null
if ($LASTEXITCODE -ne 0) { Stop-Demo "Could not create the fitness_website database." }

$count = & $mysql @mysqlArgs -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='fitness_website' AND table_type='BASE TABLE';"
if ($LASTEXITCODE -ne 0) { Stop-Demo "Could not inspect the fitness_website database." }
if ([int]($count | Select-Object -Last 1) -eq 0) {
    Write-Host "Importing the provided SQL into the empty database..."
    Get-Content -LiteralPath $schema -Raw -Encoding UTF8 | & $mysql @mysqlArgs "fitness_website"
    if ($LASTEXITCODE -ne 0) { Stop-Demo "SQL import failed. Check the XAMPP database log and README." }
} else {
    Write-Host "Existing database detected; leaving all its data untouched."
}

$missing = @()
foreach ($table in @("users", "workouts", "workout_sets", "exercises", "fitness_goals", "progress_logs")) {
    $present = & $mysql @mysqlArgs -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='fitness_website' AND table_name='$table';"
    if ($LASTEXITCODE -ne 0 -or [int]($present | Select-Object -Last 1) -lt 1) { $missing += $table }
}
# The dashboard and workout history read from these views.
foreach ($view in @("v_user_dashboard", "v_workout_summary", "v_latest_progress")) {
    $present = & $mysql @mysqlArgs -e "SELECT COUNT(*) FROM information_schema.views WHERE table_schema='fitness_website' AND table_name='$view';"
    if ($LASTEXITCODE -ne 0 -or [int]($present | Select-Object -Last 1) -lt 1) { $missing += $view }
}
if ($missing.Count -gt 0) {
    Stop-Demo ("Existing SQL schema is incomplete (" + ($missing -join ", ") + "). Back up your database and follow the README; this launcher never overwrites existing tables.")
}

if (-not [string]::IsNullOrWhiteSpace($env:OPENAI_API_KEY)) {
    Write-Host "OpenAI key available from this PowerShell environment (not displayed)."
} else {
    Write-Host "AI is optional. To enable it, create a private key at https://platform.openai.com/api-keys and put it in api/config.php (openai_api_key)."
}

$portUsed = Test-NetConnection -ComputerName 127.0.0.1 -Port 8000 -InformationLevel Quiet -WarningAction SilentlyContinue
if ($portUsed) { Stop-Demo "Port 8000 is already in use. Close the other server, then launch again." }

Write-Host "Starting the PHP server and opening http://127.0.0.1:8000/" -ForegroundColor Green
$server = Start-Process -FilePath $php -ArgumentList "-S 127.0.0.1:8000" -WorkingDirectory $project -PassThru
Start-Sleep -Seconds 2
if ($server.HasExited) { Stop-Demo "The PHP server exited unexpectedly. Check that port 8000 is available." }
Start-Process "http://127.0.0.1:8000/"
Write-Host "A PHP server is running in the background (process ID $($server.Id))."
Write-Host "To stop it later, run: Stop-Process -Id $($server.Id)"
Write-Host "To test: register, log in, save a workout, add progress, and log out."
