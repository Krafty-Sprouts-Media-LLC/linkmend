# Runs the plugin's tests with a Teme site's own Pest, against the database linkmend_test, never the site's.
# The site is the one named by TEME_PATH, or the one this folder sits in.
#   powershell -File dev\test.ps1                 all tests
#   powershell -File dev\test.ps1 --filter=Name    one test
# Needs PostgreSQL running on port 5432, and an empty database called linkmend_test, owned by teme.
$database = 'linkmend_test'
$plugin = Split-Path -Parent $PSScriptRoot
$site = if ($env:TEME_PATH) { [IO.Path]::GetFullPath($env:TEME_PATH) } else { [IO.Path]::GetFullPath((Join-Path $plugin '..\..\..')) }

if (-not (Test-Path (Join-Path $site 'vendor\bin\pest.bat'))) {
    Write-Host "Stopped: no Teme site with Pest at $site."
    exit 1
}

# With the config cached, Laravel ignores the settings below and the tests would empty the site's database.
if (Test-Path (Join-Path $site 'bootstrap\cache\config.php')) {
    Write-Host "Stopped: $site\bootstrap\cache\config.php exists, so tests could use the site's own database. Nothing was run."
    exit 1
}

# Set here as well as in phpunit.xml: Laravel reads the process's own variables first.
$env:DB_CONNECTION = 'pgsql'
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '5432'
$env:DB_DATABASE = $database
$env:REDIS_PORT = '6379'
Remove-Item Env:DB_URL -ErrorAction SilentlyContinue

Set-Location $site
$answer = (& php artisan config:show database.connections.pgsql.database --no-ansi | Out-String).Trim()

if ($answer -notmatch "[\s.]$database$") {
    Write-Host "Stopped: the tests would not use $database. Laravel answered: $answer"
    exit 1
}

Set-Location $plugin
& (Join-Path $site 'vendor\bin\pest.bat') --configuration phpunit.xml @args
exit $LASTEXITCODE
