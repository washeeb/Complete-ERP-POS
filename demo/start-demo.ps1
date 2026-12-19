# Starts the sales demo on this computer, beside the usual development copy, and opens it. Close the window to stop it.
#   .\demo\start-demo.ps1              start it
#   .\demo\start-demo.ps1 -Rebuild     first make a new demo up to today (about an hour; the one in use stays until it is ready)
param([switch]$Rebuild, [int]$Port = 8030)
$ErrorActionPreference = 'Stop'
$root = Split-Path $PSScriptRoot -Parent
$server = Join-Path $root 'server'
$php = (Get-Command php -ErrorAction Stop).Source
$env:ERP_DEMO = 'true'; $env:DB_DATABASE = 'erp_demo'; $env:APP_URL = "http://127.0.0.1:$Port"
$env:SESSION_COOKIE = 'zionex_demo_session'; $env:REDIS_PREFIX = 'erp_demo_'; $env:CACHE_PREFIX = 'erp_demo_'
Push-Location $server
$clock = $null
try {
    if ($Rebuild) {
        # The pages first: without this the demo opens with the buttons of the last time they were built.
        if (Get-Command npm -ErrorAction SilentlyContinue) {
            Push-Location (Join-Path $root 'pos')
            try {
                foreach ($step in 'build:office', 'build:server') {
                    & npm run $step
                    if ($LASTEXITCODE -ne 0) { throw "The pages could not be built ($step); the demo you had is untouched. The reason is above." }
                }
            } finally { Pop-Location }
        }
        & $php artisan erp:demo-build --swap
        if ($LASTEXITCODE -ne 0) { throw 'The new demo was not made; the one you had is untouched. The reason is above.' }
    }
    # Sensors, postings and reminders keep moving while the demo is open (and a new demo is made at 01:00 if it stays open).
    $clock = Start-Process $php -ArgumentList 'artisan', 'schedule:work' -NoNewWindow -PassThru -RedirectStandardOutput (Join-Path $env:TEMP 'zionex-demo-clock.txt')
    Start-Process "http://127.0.0.1:$Port/office/"
    Write-Host "The demo is open at http://127.0.0.1:$Port/office/ (till: http://127.0.0.1:$Port/pos/). Close this window to stop it."
    & $php -S "127.0.0.1:$Port" -t public (Join-Path $PSScriptRoot 'router.php')
} finally {
    if ($clock -and -not $clock.HasExited) { & taskkill /PID $clock.Id /T /F | Out-Null } # this script's own clock and what it started
    Pop-Location
}
