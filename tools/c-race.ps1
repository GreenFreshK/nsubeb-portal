Set-Location "$PSScriptRoot\.."
foreach ($round in 1,2){
$prefix=[guid]::NewGuid().ToString('N').Substring(0,12)
foreach ($op in 'create','race'){
$workers=1..4 | ForEach-Object {Start-Process php -WindowStyle Hidden -PassThru -ArgumentList @('tools/phase5b-race.php',$op,$prefix,$_) -RedirectStandardOutput "storage/c-race-$round-$op-$_.txt" -RedirectStandardError "storage/c-race-$round-$op-$_.err"}
$workers | Wait-Process
Get-Content "storage/c-race-$round-$op-*.txt"
}
}
