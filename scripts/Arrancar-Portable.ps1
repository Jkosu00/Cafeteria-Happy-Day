param([switch]$SinNavegador)
$ErrorActionPreference='Stop'
$project=(Resolve-Path (Split-Path -Parent $PSScriptRoot)).Path
Set-Location -LiteralPath $project
. (Join-Path $PSScriptRoot 'Directorio-Portable.ps1')
. (Join-Path $PSScriptRoot 'Actualizar-HappyDay.ps1')
$local=Get-HappyDayPortableDirectory $project
New-Item -ItemType Directory -Path $local -Force | Out-Null
$private=Join-Path $local 'private'
$runtime=Join-Path $project '.runtime'
$phpRoot=Join-Path $runtime 'php'
$php=Join-Path $phpRoot 'php.exe'
$pg=Join-Path $runtime 'pgsql\bin'
$cluster=Join-Path $local 'pgdata'
$envFile=Join-Path $project '.env'
$ready=Join-Path $local 'instalado'
$utf8=[Text.UTF8Encoding]::new($false)

function Get-LoopbackPort([int]$Preferred) {
    for($i=$Preferred; $i -lt $Preferred+20; $i++) {
        $listener=New-Object Net.Sockets.TcpListener ([Net.IPAddress]::Loopback),$i
        try {$listener.Start();return $i} catch [Net.Sockets.SocketException] {} finally {$listener.Stop()}
    }
    throw 'No hay un puerto local disponible.'
}
function Read-HappyDayValue([string]$Key) {
    $line=Get-Content -LiteralPath $envFile -Encoding utf8 | Where-Object { $_.StartsWith($Key+'=') } | Select-Object -First 1
    if (!$line) {return ''}
    return $line.Substring($Key.Length+1).Trim('"')
}

$phpIni=Join-Path $phpRoot 'php.ini'
$opcache=Join-Path $local 'opcache'
New-Item -ItemType Directory -Path $opcache -Force | Out-Null
$modules=@('curl','fileinfo','gd','intl','mbstring','openssl','pdo_pgsql','pdo_sqlite','zip')
$ini=@(('extension_dir="'+(Join-Path $phpRoot 'ext')+'"'),'memory_limit=384M','upload_max_filesize=10M','post_max_size=16M','date.timezone=America/El_Salvador',
    'zend_extension=opcache','opcache.enable_cli=1',('opcache.file_cache="'+$opcache.Replace('\','/')+'"'),
    'opcache.file_cache_only=1','opcache.file_cache_fallback=1','opcache.validate_timestamps=1','opcache.revalidate_freq=1')
$ini+= $modules | ForEach-Object {'extension='+$_}
[IO.File]::WriteAllLines($phpIni,$ini,$utf8)
if(!(Test-Path -LiteralPath $envFile)){
    if(Test-Path -LiteralPath $cluster){throw 'Se encontró una base existente. Restaura el archivo .env de esta instalación.'}
    $dbPort=Get-LoopbackPort 55433
    $httpPort=Get-LoopbackPort 8767
    $pass=[Guid]::NewGuid().ToString('N')+[Guid]::NewGuid().ToString('N')
    $content=@(
        'APP_NAME="Cafetería Happy Day"','APP_ENV=local','APP_KEY=','APP_DEBUG=false',("APP_URL=http://127.0.0.1:$httpPort"),
        'APP_LOCALE=es','APP_FALLBACK_LOCALE=es','APP_TIMEZONE=America/El_Salvador','DB_CONNECTION=pgsql','DB_HOST=127.0.0.1',
        "DB_PORT=$dbPort",'DB_DATABASE=happy_day','DB_USERNAME=happy_day',"DB_PASSWORD=$pass",'SESSION_DRIVER=database','CACHE_STORE=file',
        'QUEUE_CONNECTION=database',('HAPPY_DAY_PRIVATE_PATH="'+$private.Replace('\','/')+'"')
    )
    [IO.File]::WriteAllLines($envFile,$content,$utf8)
}
$dbPort=[int](Read-HappyDayValue 'DB_PORT')
$base=Read-HappyDayValue 'APP_URL'
$httpPort=([uri]$base).Port
$pass=Read-HappyDayValue 'DB_PASSWORD'
if(!$pass -or !$dbPort -or $httpPort -le 0){throw 'La configuración local no está completa.'}
if(!(Test-Path -LiteralPath (Join-Path $cluster 'PG_VERSION'))){
    $pwFile=Join-Path $local 'init-password'
    [IO.File]::WriteAllText($pwFile,$pass,$utf8)
    try {
        & (Join-Path $pg 'initdb.exe') -D $cluster -U happy_day --auth-host=scram-sha-256 --auth-local=scram-sha-256 "--pwfile=$pwFile" --locale=C --encoding=UTF8
        if($LASTEXITCODE){throw 'Falló la preparación de PostgreSQL.'}
    }finally{ if(Test-Path -LiteralPath $pwFile){Remove-Item -LiteralPath $pwFile} }
    Add-Content -LiteralPath (Join-Path $cluster 'postgresql.conf') -Value @("listen_addresses='127.0.0.1'","port=$dbPort")
}
Start-HappyDayDatabase (Join-Path $pg 'pg_ctl.exe') $cluster $local
if(!(Test-Path -LiteralPath $ready)){
    $env:PGPASSWORD=$pass
    $env:PGCONNECT_TIMEOUT='8'
    try {
        $exists=& (Join-Path $pg 'psql.exe') -h 127.0.0.1 -p $dbPort -U happy_day -d postgres -w -A -t -c "SELECT 1 FROM pg_database WHERE datname='happy_day'"
        if($LASTEXITCODE){throw 'No se pudo conectar a PostgreSQL.'}
        if($exists -ne '1'){
            & (Join-Path $pg 'createdb.exe') -h 127.0.0.1 -p $dbPort -U happy_day -w happy_day
            if($LASTEXITCODE){throw 'No se pudo crear la base local.'}
        }
    }finally{Remove-Item Env:PGPASSWORD,Env:PGCONNECT_TIMEOUT}
    if(!(Read-HappyDayValue 'APP_KEY')){
        & $php artisan key:generate --force
        if($LASTEXITCODE){throw 'No se pudo crear la clave local.'}
    }
    Update-HappyDay $project $local $php $false
    [IO.File]::WriteAllText($ready,'Listo',$utf8)
} else {
    Update-HappyDay $project $local $php $true
}
Start-HappyDayWorker $project $local $php
$digest=[Security.Cryptography.SHA256]::Create()
try { $fingerprint=-join ($digest.ComputeHash([Text.Encoding]::UTF8.GetBytes((Read-HappyDayValue 'APP_KEY'))) | ForEach-Object {$_.ToString('x2')}) }
finally { $digest.Dispose() }
function Test-Portal {
    try { (Invoke-WebRequest -Uri "$base/estado-local" -UseBasicParsing -TimeoutSec 2).Content.Trim() -eq $fingerprint }
    catch { $false }
}
if(!(Test-Portal)) {
    $free=Get-LoopbackPort $httpPort
    if($free -ne $httpPort){
        $httpPort=$free
        $base="http://127.0.0.1:$httpPort"
        $updated=Get-Content -LiteralPath $envFile -Encoding utf8 | ForEach-Object {if($_.StartsWith('APP_URL=')){"APP_URL=$base"}else{$_}}
        [IO.File]::WriteAllLines($envFile,[string[]]$updated,$utf8)
    }
    $web=@('-d','opcache.file_cache_only=0','-S',("127.0.0.1:$httpPort"),'../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')
    Start-Process -FilePath $php -ArgumentList $web -WorkingDirectory (Join-Path $project 'public') -WindowStyle Hidden -RedirectStandardOutput (Join-Path $local 'http.log') -RedirectStandardError (Join-Path $local 'http-error.log')
    for($i=0;$i -lt 30 -and !(Test-Portal);$i++){Start-Sleep -Milliseconds 350}
    if(!(Test-Portal)){throw 'La aplicación no respondió. Consulta http-error.log en el directorio local.'}
}
Write-Output ("Aplicación disponible en "+$base)
if(!$SinNavegador){ Start-Process "$base/inicio" }
