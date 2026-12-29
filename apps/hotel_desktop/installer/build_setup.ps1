# Builds the Windows app and packs it into a single installer (FondoqPlusSetup.exe).
$ErrorActionPreference = 'Stop'
$appDir = Split-Path $PSScriptRoot -Parent
$release = Join-Path $appDir 'build\windows\x64\runner\Release'

$iscc = @(
    "${env:ProgramFiles(x86)}\Inno Setup 6\ISCC.exe",
    "$env:ProgramFiles\Inno Setup 6\ISCC.exe",
    "$env:LOCALAPPDATA\Programs\Inno Setup 6\ISCC.exe"
) | Where-Object { Test-Path $_ } | Select-Object -First 1
if (-not $iscc) { throw 'Inno Setup 6 not found. Install it with: winget install JRSoftware.InnoSetup' }
if (-not (Get-Command flutter -ErrorAction SilentlyContinue)) { throw 'Flutter is not installed or not in PATH.' }

Push-Location $appDir
try {
    flutter pub get
    if ($LASTEXITCODE -ne 0) { throw 'flutter pub get failed' }
    flutter build windows --release
    if ($LASTEXITCODE -ne 0) { throw 'flutter build failed' }
} finally { Pop-Location }

# Visual C++ runtime, so the app also starts on a clean PC
foreach ($dll in 'msvcp140.dll', 'vcruntime140.dll', 'vcruntime140_1.dll') {
    Copy-Item (Join-Path $env:SystemRoot "System32\$dll") $release -Force
}

$version = ((Select-String -Path (Join-Path $appDir 'pubspec.yaml') -Pattern '^version:\s*([0-9.]+)').Matches[0].Groups[1].Value)
& $iscc "/DAppVersion=$version" (Join-Path $PSScriptRoot 'hotel_desktop.iss')
if ($LASTEXITCODE -ne 0) { throw 'Inno Setup failed' }

Write-Host "Done: $(Join-Path $PSScriptRoot 'output\FondoqPlusSetup.exe')" -ForegroundColor Green
