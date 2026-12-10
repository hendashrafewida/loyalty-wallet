$ErrorActionPreference = 'Stop'

$phpPath = $env:LARAGON_PHP
if (-not $phpPath) {
    $phpPath = Get-ChildItem 'F:\laragon\bin\php' -Directory -Filter 'php-8.3*' -ErrorAction SilentlyContinue |
        Sort-Object Name -Descending |
        ForEach-Object { Join-Path $_.FullName 'php.exe' } |
        Where-Object { Test-Path $_ } |
        Select-Object -First 1
}

if (-not $phpPath -or -not (Test-Path $phpPath)) {
    throw 'PHP 8.3 was not found. Set LARAGON_PHP to the full path of php.exe.'
}

$env:PHP_INI_SCAN_DIR = ';' + (Join-Path $PSScriptRoot 'php-ext')
& $phpPath artisan serve --host=0.0.0.0 --port=8000
exit $LASTEXITCODE
