# Builds the guest app for phone browsers and puts it in public/app.
# Run from anywhere:  powershell -ExecutionPolicy Bypass -File apps\hotel_mobile\build_web.ps1
$ErrorActionPreference = 'Stop'
$app = $PSScriptRoot
$target = Join-Path $app '..\..\public\app'

Push-Location $app
try {
    flutter build web --release --base-href /app/
    if ($LASTEXITCODE -ne 0) { throw 'flutter build web failed' }
} finally {
    Pop-Location
}

if (Test-Path $target) { Remove-Item $target -Recurse -Force }
Copy-Item (Join-Path $app 'build\web') $target -Recurse
Write-Host "Done. The web app is in public\app"
