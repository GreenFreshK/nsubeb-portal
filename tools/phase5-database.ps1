$ErrorActionPreference='Stop'
Set-Location "$PSScriptRoot\.."
$dir=Join-Path (Get-Location) 'storage\phase5-db'
if(!(Test-Path "$dir/mysql") -or !(Test-Path 'storage/phase5-root')){throw 'Missing local Phase 5 instance'}
if((netstat -ano | Select-String ':3387 .*LISTENING')){throw 'Port already in use'}
# The buffer pool preload is off: on 19 December 2026 the server crashed at start, right after crash recovery, with it
# on (os0file.cc line 6132). Native async I/O stays ON: with it off (simulated I/O), on 21 December 2026 large tables
# lost page writes (pages read back empty, btr0pcur.cc 527 / btr0btr.cc 5035). The database was then rebuilt from a
# dump. The change buffer and the adaptive hash index are off as extra care.
$p=Start-Process C:\xampp\mysql\bin\mysqld.exe -WindowStyle Hidden -PassThru -ArgumentList @('--no-defaults','--basedir=C:/xampp/mysql',("--datadir="+$dir),'--bind-address=127.0.0.1','--port=3387','--skip-name-resolve','--local-infile=0','--innodb-buffer-pool-load-at-startup=0','--innodb-change-buffering=none','--innodb-adaptive-hash-index=0','--log-error=phase5.err')
# Crash recovery can take half a minute, so wait for the port, then make sure the server stays up.
for($i=0;$i -lt 120 -and !$p.HasExited;$i++){
  if((netstat -ano | Select-String '127\.0\.0\.1:3387 .*LISTENING')){break}
  Start-Sleep 1
}
if($p.WaitForExit(5000)){throw 'Database process stopped. Read storage/phase5-db/phase5.err'}
if(!(netstat -ano | Select-String '127\.0\.0\.1:3387 .*LISTENING')){throw 'Database is not listening yet. Read storage/phase5-db/phase5.err'}
Write-Output $p.Id
