Set-Location "$PSScriptRoot\.."
$dir=Join-Path (Get-Location) 'storage/phase5-software'
$p=Start-Process 'C:/Program Files/Google/Chrome/Application/chrome.exe' -WindowStyle Hidden -ArgumentList @('--headless=new','--disable-background-networking','--disable-sync','--disable-gpu','--in-process-gpu','--disable-extensions','--disable-component-update','--host-resolver-rules="MAP * ~NOTFOUND, EXCLUDE 127.0.0.1"','--no-first-run','--no-default-browser-check','--disable-crash-reporter',('--user-data-dir='+$dir),'--remote-debugging-port=9489','--remote-debugging-address=127.0.0.1','about:blank') -PassThru -RedirectStandardError 'storage/registry-chrome.log'
Start-Sleep 3
$p.Id
$p.HasExited


