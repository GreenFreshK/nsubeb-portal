Set-Location "$PSScriptRoot\..\public"
$p=Start-Process php -ArgumentList @('-S','127.0.0.1:8013','-t','.','../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php') -WindowStyle Hidden -PassThru -RedirectStandardError '../storage/server.log'
Write-Output $p.Id