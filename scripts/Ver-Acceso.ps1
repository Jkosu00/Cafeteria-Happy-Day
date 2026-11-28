$project=Split-Path -Parent $PSScriptRoot
$local=Join-Path $env:LOCALAPPDATA 'CafeteriaHappyDay'
if(Test-Path -LiteralPath (Join-Path $project '.runtime\portable.flag')) {
    . (Join-Path $PSScriptRoot 'Directorio-Portable.ps1')
    $local=Get-HappyDayPortableDirectory $project
}
$credentials=Join-Path $local 'acceso-local.txt'
if(!(Test-Path -LiteralPath $credentials)){throw 'Ejecuta Abrir Happy Day.cmd una vez para crear el acceso de esta instalación.'}
Start-Process notepad.exe -ArgumentList ('"'+$credentials+'"')

