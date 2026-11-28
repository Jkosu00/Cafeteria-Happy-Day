function Get-HappyDayPortableDirectory([string]$ProjectPath) {
    $digest=[Security.Cryptography.SHA256]::Create()
    try { $bytes=$digest.ComputeHash([Text.Encoding]::UTF8.GetBytes($ProjectPath.ToLowerInvariant())) }
    finally { $digest.Dispose() }
    $id=-join ($bytes[0..5] | ForEach-Object {$_.ToString('x2')})
    return (Join-Path $env:LOCALAPPDATA "CafeteriaHappyDayPortatil\$id")
}

