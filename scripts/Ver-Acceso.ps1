$ErrorActionPreference='Stop'
$project=Split-Path -Parent $PSScriptRoot
$local=Join-Path $env:LOCALAPPDATA 'CafeteriaHappyDay'
if(Test-Path -LiteralPath (Join-Path $project '.runtime\portable.flag')) {
    . (Join-Path $PSScriptRoot 'Directorio-Portable.ps1')
    $local=Get-HappyDayPortableDirectory $project
}
$credentials=Join-Path $local 'accesos\inicio.json'
if(!(Test-Path -LiteralPath $credentials)){throw 'Abre Happy Day una vez para crear los accesos iniciales de esta instalación.'}
Start-Process notepad.exe -ArgumentList ('"'+$credentials+'"')
