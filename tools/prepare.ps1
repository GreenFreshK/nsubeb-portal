Set-Location "$PSScriptRoot\.."
foreach ($path in @('bootstrap/cache','storage/app/private','storage/framework/cache/data','storage/framework/sessions','storage/framework/views','storage/logs')) {
    New-Item -ItemType Directory -Force -Path $path | Out-Null
}