$ErrorActionPreference='Stop'
if(Test-Path "$PSScriptRoot/../storage/phase5-db"){throw 'Original offline. Use tools/phase5-database.ps1'}
Set-Location "$PSScriptRoot\.."
$dir=Join-Path (Get-Location) 'storage\dev-db'
$key=Join-Path (Get-Location) 'storage\dev-root'
if (!(Test-Path $dir)) {
    if ((Test-Path $key) -or (Test-Path .env)) {throw 'Unexpected existing configuration'}
    $pw=[guid]::NewGuid().ToString('N')
    Set-Content $key $pw -Encoding ascii
    & C:\xampp\mysql\bin\mysql_install_db.exe "--datadir=$dir" "--password=$pw" --port=3387 --silent *> $null
    if ($LASTEXITCODE) {throw 'Database initialization failed'}
}
if (!(Test-Path $key)) {throw 'Not a portal database'}
$p=Start-Process C:\xampp\mysql\bin\mysqld.exe -WindowStyle Hidden -PassThru -ArgumentList @('--no-defaults','--basedir=C:/xampp/mysql',("--datadir="+$dir),'--bind-address=127.0.0.1','--port=3387','--skip-name-resolve','--local-infile=0')
Start-Sleep 4
if ($p.HasExited) {throw 'Database process stopped'}
Write-Output $p.Id
