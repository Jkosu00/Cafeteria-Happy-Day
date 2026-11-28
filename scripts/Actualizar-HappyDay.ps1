function Start-HappyDayDatabase([string]$Pg, [string]$Cluster, [string]$LocalData) {
    & $Pg -D $Cluster status | Out-Null
    if(!$LASTEXITCODE){return}
    $postgresLog=Join-Path $LocalData 'postgres.log'
    $arguments=@('-D',('"'+$Cluster+'"'),'-l',('"'+$postgresLog+'"'),'-w','-t','55','start')
    $server=Start-Process -FilePath $Pg -ArgumentList $arguments -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $LocalData 'postgres-inicio.log') -RedirectStandardError (Join-Path $LocalData 'postgres-inicio-error.log')
    if(!$server.WaitForExit(58000) -or $server.ExitCode -ne 0) {
        throw 'PostgreSQL no inició. Revisa postgres.log en el directorio local y vuelve a abrir.'
    }
}

function Update-HappyDay([string]$Project, [string]$Data, [string]$Php, [bool]$HasPreviousInstall) {
    $version=(Get-Content -LiteralPath (Join-Path $Project 'VERSION') -Raw).Trim()
    $versionFile=Join-Path $Data 'version-aplicada'
    $previous=if(Test-Path -LiteralPath $versionFile){(Get-Content -LiteralPath $versionFile -Raw).Trim()}else{''}
    if($previous -eq $version){return}
    if($previous -and [version]$previous -gt [version]$version){throw 'La base se actualizó con una edición de Happy Day más reciente.'}
    $lock=[IO.File]::Open((Join-Path $Data 'version.lock'),[IO.FileMode]::OpenOrCreate,[IO.FileAccess]::ReadWrite,[IO.FileShare]::None)
    try {
        if((Test-Path -LiteralPath $versionFile) -and (Get-Content -LiteralPath $versionFile -Raw).Trim() -eq $version){return}
        if($HasPreviousInstall){
            $backups=Join-Path $Data 'respaldos'
            New-Item -ItemType Directory -Path $backups -Force | Out-Null
            & $Php artisan happyday:backup $backups
            if($LASTEXITCODE){throw 'No se pudo obtener el respaldo previo. Corrige el espacio disponible y vuelve a abrir.'}
        }
        & $Php artisan migrate --seed --force
        if($LASTEXITCODE){throw 'Falló la actualización. Conserva el respaldo y revisa el mensaje de Laravel.'}
        $access=Join-Path $Data 'accesos'
        New-Item -ItemType Directory -Path $access -Force | Out-Null
        $identity=[Security.Principal.WindowsIdentity]::GetCurrent().User.Value
        & icacls.exe $access '/inheritance:r' '/grant:r' ("*${identity}:(OI)(CI)F") | Out-Null
        if($LASTEXITCODE){throw 'No se pudo proteger el directorio de acceso inicial.'}
        & $Php artisan happyday:empresa (Join-Path $access 'inicio.json')
        if($LASTEXITCODE){throw 'No se pudieron habilitar los puestos. Vuelve a abrir la aplicación.'}
        & $Php artisan view:cache
        if($LASTEXITCODE){throw 'No se pudieron preparar las pantallas.'}
        [IO.File]::WriteAllText($versionFile,$version,[Text.UTF8Encoding]::new($false))
    } finally {
        $lock.Dispose()
    }
}

function Start-HappyDayWorker([string]$Project, [string]$Data, [string]$Php) {
    $workerFile=Join-Path $Data 'programador.pid'
    $worker=$null
    if(Test-Path -LiteralPath $workerFile){
        $identity=(Get-Content -LiteralPath $workerFile -Raw).Trim().Split('|')
        if($identity.Count -eq 2 -and $identity[0] -match '^\d+$') {
            $candidate=Get-Process -Id ([int]$identity[0]) -ErrorAction SilentlyContinue
            if($candidate -and $candidate.Path -eq $Php -and $candidate.StartTime.ToUniversalTime().Ticks.ToString() -eq $identity[1]){$worker=$candidate}
        }
    }
    if(!$worker){
        & $Php artisan happyday:simular-pendientes | Out-Null
        if($LASTEXITCODE){throw 'No se pudo revisar la cola de comprobantes pendientes.'}
        $worker=Start-Process -FilePath $Php -ArgumentList @('artisan','schedule:work','--no-interaction') -WorkingDirectory $Project -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $Data 'programador.log') -RedirectStandardError (Join-Path $Data 'programador-error.log')
        [IO.File]::WriteAllText($workerFile,($worker.Id.ToString()+'|'+$worker.StartTime.ToUniversalTime().Ticks.ToString()))
    }
}
