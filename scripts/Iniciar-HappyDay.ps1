param([switch]$SinNavegador)
$ErrorActionPreference='Stop'
$project=Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $project
$runtime=Join-Path $project '.runtime'
if(Test-Path -LiteralPath (Join-Path $runtime 'portable.flag')){
    & (Join-Path $PSScriptRoot 'Arrancar-Portable.ps1') -SinNavegador:$SinNavegador
    return
}
$php=Join-Path $runtime 'php\php.exe'
$pg=Join-Path $runtime 'pgsql\bin\pg_ctl.exe'
$local=Join-Path $env:LOCALAPPDATA 'CafeteriaHappyDay'
$pgData=Join-Path $local 'pgdata'
if (!(Test-Path -LiteralPath $pgData)) { $pgData=Join-Path $runtime 'pgdata' }
if (!(Test-Path -LiteralPath $php) -or !(Test-Path -LiteralPath $pg) -or !(Test-Path -LiteralPath $pgData)) {
    throw 'La instalación portátil no está disponible. Consulta la instalación con Docker en README.md.'
}
& $pg -D $pgData status | Out-Null
if ($LASTEXITCODE -ne 0) {
    & $pg -D $pgData -l (Join-Path $local 'postgres.log') -w start
    if ($LASTEXITCODE -ne 0) { throw 'PostgreSQL no inició. Revisa el registro local de PostgreSQL.' }
}
$base='http://127.0.0.1:8765'
function Test-App {
    try { (Invoke-WebRequest -Uri "$base/up" -TimeoutSec 2).StatusCode -eq 200 }
    catch { $false }
}
if (!(Test-App)) {
    Start-Process -FilePath $php -ArgumentList @('artisan','serve','--host=127.0.0.1','--port=8765','--no-reload') -WorkingDirectory $project -WindowStyle Hidden -RedirectStandardOutput (Join-Path $runtime 'http.log') -RedirectStandardError (Join-Path $runtime 'http-error.log')
    for ($i=0;$i -lt 20 -and !(Test-App);$i++) { Start-Sleep -Milliseconds 350 }
    if (!(Test-App)) { throw 'Laravel no respondió. Revisa .runtime/http-error.log.' }
}
if (!$SinNavegador) { Start-Process "$base/inicio" }

