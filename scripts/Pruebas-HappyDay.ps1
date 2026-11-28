param([string]$Filtro='')
$ErrorActionPreference='Stop'
Set-Location -LiteralPath (Split-Path -Parent $PSScriptRoot)
$php=(Resolve-Path -LiteralPath '.runtime/php/php.exe').Path
$env:DB_CONNECTION='pgsql'
$env:DB_DATABASE='happy_day_test'
if ($Filtro) { & $php artisan test --filter="$Filtro" } else { & $php artisan test }
exit $LASTEXITCODE

