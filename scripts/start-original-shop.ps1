$ErrorActionPreference = 'Stop'
$projectRoot = Split-Path -Parent $PSScriptRoot
$privateRoot = Join-Path $projectRoot 'storage/app/private'
$runtimeRoot = Join-Path $privateRoot 'original-shop-1.19.8'
$phpBinary = Join-Path $privateRoot 'php83-original-shop/php.exe'
if (!(Test-Path -LiteralPath "$runtimeRoot/storage/installed") -or !(Test-Path -LiteralPath $phpBinary)) {
    throw 'Original shop has not been installed locally.'
}
function Test-LocalPort([int] $Port) {
    $client = [Net.Sockets.TcpClient]::new()
    try { $client.Connect('127.0.0.1', $Port); return $true } catch { return $false } finally { $client.Dispose() }
}
if (!(Test-LocalPort 3318)) {
    Start-Process -FilePath 'C:/xampp/mysql/bin/mysqld.exe' -WindowStyle Hidden -ArgumentList @("--defaults-file=$privateRoot/original-shop-db/my.ini", '--bind-address=127.0.0.1', '--skip-log-bin') -WorkingDirectory $projectRoot | Out-Null
}
if (!(Test-LocalPort 8029)) {
    Start-Process -FilePath $phpBinary -WindowStyle Hidden -ArgumentList @('-S', '127.0.0.1:8029', '-t', 'public', 'server.php') -WorkingDirectory $runtimeRoot -RedirectStandardOutput "$privateRoot/original-shop-server.out.log" -RedirectStandardError "$privateRoot/original-shop-server.err.log" | Out-Null
}
Write-Output 'Original Laravel Shop started locally. Enter through http://127.0.0.1:8017/site-admin.'
