param([string]$Playwright='playwright',[string]$Navegador='', [string]$Capturas='', [switch]$Mostrador)
$ErrorActionPreference='Stop'
$project=Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $project
$php=(Resolve-Path -LiteralPath '.runtime/php/php.exe').Path
$local=Join-Path $env:LOCALAPPDATA 'CafeteriaHappyDay'
$runtime=Join-Path $project '.runtime'
& 'scripts/Iniciar-HappyDay.ps1' -SinNavegador
$database=if($Mostrador){'happy_day_pos_browser'}else{'happy_day_browser'}
$port=if($Mostrador){8771}else{8766}
& $php 'scripts/preparar-pruebas-navegador.php' $database
if($LASTEXITCODE){exit $LASTEXITCODE}
$env:APP_ENV='testing'
$env:DB_DATABASE=$database
$env:HAPPY_DAY_DEMO_PASSWORD='HD-'+[Guid]::NewGuid().ToString('N')
$env:HAPPY_DAY_DEMO_REVIEW_PASSWORD='HD-'+[Guid]::NewGuid().ToString('N')
$env:HAPPY_DAY_PRIVATE_PATH=(Join-Path $local ('private-'+$database))
$env:APP_URL="http://127.0.0.1:$port"
& $php artisan migrate:fresh --seed --force
if($LASTEXITCODE){exit $LASTEXITCODE}
& $php artisan happyday:demo
if($LASTEXITCODE){exit $LASTEXITCODE}
if($Mostrador){
    & $php artisan happyday:mostrador-demo
    if($LASTEXITCODE){exit $LASTEXITCODE}
}
$env:HAPPY_DAY_BROWSER_PASSWORD=$env:HAPPY_DAY_DEMO_PASSWORD
$env:HAPPY_DAY_BROWSER_URL=$env:APP_URL
$env:HAPPY_DAY_PLAYWRIGHT=$Playwright
if ($Navegador) { $env:HAPPY_DAY_BROWSER_EXE=$Navegador }
if ($Capturas) { $env:HAPPY_DAY_SCREENSHOTS=$Capturas }
$web=Start-Process -FilePath $php -ArgumentList @('-S',"127.0.0.1:$port",'../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php') -WorkingDirectory (Join-Path $project 'public') -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $runtime 'browser.log') -RedirectStandardError (Join-Path $runtime 'browser-error.log')
try {
    if($Mostrador) {
        $env:HAPPY_DAY_BROWSER_PEER='http://127.0.0.1:8772'
        $peer=Start-Process -FilePath $php -ArgumentList @('-S','127.0.0.1:8772','../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php') -WorkingDirectory (Join-Path $project 'public') -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $runtime 'browser-peer.log') -RedirectStandardError (Join-Path $runtime 'browser-peer-error.log')
    }
    $ready=$false
    for($i=0;$i -lt 25 -and !$ready;$i++){
        try{
            $ready=(Invoke-WebRequest -Uri "$env:APP_URL/up" -UseBasicParsing -TimeoutSec 2).StatusCode -eq 200
            if($Mostrador -and $ready){$ready=(Invoke-WebRequest -Uri "$env:HAPPY_DAY_BROWSER_PEER/up" -UseBasicParsing -TimeoutSec 2).StatusCode -eq 200}
        }catch{$ready=$false;Start-Sleep -Milliseconds 350}
    }
    if(!$ready){throw 'La instancia de pruebas de navegador no respondió.'}
    if($Mostrador){node 'tests/browser/mostrador.cjs'}else{node 'tests/browser/jornada-final.cjs'}
    exit $LASTEXITCODE
}finally {
    if(!$web.HasExited){Stop-Process -Id $web.Id}
    if($peer -and !$peer.HasExited){Stop-Process -Id $peer.Id}
}
