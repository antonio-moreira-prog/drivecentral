# Gera o instalador Windows do Drive Central.
#
# Pré-requisitos (somente na máquina de build): Docker Desktop, Node 22,
# Rust (rustup, toolchain MSVC) e Visual Studio Build Tools (C++).
#
# Uso (na raiz do repositório):
#   powershell -ExecutionPolicy Bypass -File launcher\scripts\build-release.ps1
# Assinatura Authenticode (opcional, recomendada para distribuir):
#   $env:DC_SIGN_THUMBPRINT = '<impressão digital do certificado no repositório do Windows>'
#   ou $env:DC_SIGN_COMMAND = 'comando de assinatura com %1 no lugar do arquivo'
#     (ex.: Azure Trusted Signing / SignPath). Sem nenhum dos dois, o instalador
#     sai sem assinatura e o SmartScreen mostra o aviso de editor desconhecido.
# -SkipBuild: usa as imagens já construídas (não recompila).
# -SkipImages: não embute as imagens (instalador só para teste nesta máquina).
param([switch]$SkipBuild, [switch]$SkipImages)

$ErrorActionPreference = 'Stop'
$repo = Resolve-Path (Join-Path $PSScriptRoot '..\..')
$launcher = Join-Path $repo 'launcher'
$conf = Get-Content (Join-Path $launcher 'src-tauri\tauri.conf.json') -Raw | ConvertFrom-Json
$version = $conf.version

# Fonte única da versão: arquivo VERSION. Todos os manifestos precisam bater.
$expected = (Get-Content (Join-Path $repo 'VERSION') -Raw).Trim()
$cargoLine = Select-String -Path (Join-Path $launcher 'src-tauri\Cargo.toml') -Pattern '^version\s*=\s*"([^"]+)"' | Select-Object -First 1
$cargoVersion = $cargoLine.Matches[0].Groups[1].Value
$npmVersion = (Get-Content (Join-Path $launcher 'package.json') -Raw | ConvertFrom-Json).version
foreach ($pair in @(@('tauri.conf.json', $version), @('Cargo.toml', $cargoVersion), @('launcher/package.json', $npmVersion))) {
    if ($pair[1] -ne $expected) { throw "Versão inconsistente: VERSION=$expected, $($pair[0])=$($pair[1])" }
}

Write-Host "== Drive Central $version =="

if (-not $SkipBuild -and -not $SkipImages) {
    Write-Host '1/4 Construindo imagens Docker...'
    $env:DC_HOME = Join-Path $env:LOCALAPPDATA 'DriveCentral'
    $env:DC_VERSION = $version
    & docker compose -f (Join-Path $repo 'docker\compose.yaml') -f (Join-Path $repo 'docker\compose.build.yaml') build
    if ($LASTEXITCODE -ne 0) { throw 'Falha no build das imagens.' }
}

Write-Host '2/4 Preparando recursos (compose + imagens)...'
& powershell -NoProfile -ExecutionPolicy Bypass -File (Join-Path $PSScriptRoot 'prepare-resources.ps1') @(if ($SkipImages) { '-SkipImages' })
if ($LASTEXITCODE -ne 0) { throw 'Falha ao preparar recursos.' }

Write-Host '3/4 Compilando launcher e instalador (Tauri/NSIS)...'
# O Tauri copia os recursos para target\release\resources; sem limpar, imagens
# de versões anteriores entrariam no instalador.
$targetRoot = if ($env:CARGO_TARGET_DIR) { $env:CARGO_TARGET_DIR } else { Join-Path $launcher 'src-tauri\target' }
$staleResources = Join-Path $targetRoot 'release\resources'
if (Test-Path $staleResources) { Remove-Item -Recurse -Force $staleResources }
Get-ChildItem (Join-Path $launcher 'src-tauri\resources\images') -Filter 'drivecentral-images-*' -ErrorAction SilentlyContinue |
    Where-Object { $_.Name -notlike "drivecentral-images-$version.tar*" } | Remove-Item -Force
Push-Location $launcher
try {
    & npm ci --no-audit --no-fund

    $tauriArgs = @('tauri', 'build')
    $sign = @{}
    if ($env:DC_SIGN_THUMBPRINT) {
        $sign = @{ certificateThumbprint = $env:DC_SIGN_THUMBPRINT; digestAlgorithm = 'sha256'; timestampUrl = ($env:DC_SIGN_TIMESTAMP_URL, 'http://timestamp.digicert.com' | Where-Object { $_ } | Select-Object -First 1) }
    } elseif ($env:DC_SIGN_COMMAND) {
        $sign = @{ signCommand = $env:DC_SIGN_COMMAND }
    }
    if ($sign.Count -gt 0) {
        Write-Host '   Assinatura Authenticode habilitada.'
        $override = Join-Path $env:TEMP 'drivecentral-sign.json'
        # Sem BOM (o parser JSON do Tauri não aceita BOM).
        [IO.File]::WriteAllText($override, (@{ bundle = @{ windows = $sign } } | ConvertTo-Json -Depth 5))
        $tauriArgs += @('--config', $override)
    } else {
        Write-Warning 'Sem certificado (DC_SIGN_THUMBPRINT/DC_SIGN_COMMAND): instalador NÃO assinado.'
    }

    & npx @tauriArgs
    if ($LASTEXITCODE -ne 0) { throw 'Falha no build do Tauri.' }
} finally {
    Pop-Location
}

Write-Host '4/4 Verificando assinatura e calculando SHA-256...'
$targetDir = if ($env:CARGO_TARGET_DIR) { $env:CARGO_TARGET_DIR } else { Join-Path $launcher 'src-tauri\target' }
$bundle = Join-Path $targetDir 'release\bundle\nsis'
Get-ChildItem $bundle -Filter '*.exe' | ForEach-Object {
    $sig = Get-AuthenticodeSignature $_.FullName
    Write-Host "   Assinatura: $($sig.Status) $($sig.SignerCertificate.Subject)"
    $hash = (Get-FileHash $_.FullName -Algorithm SHA256).Hash.ToLower()
    "$hash  $($_.Name)" | Out-File -Encoding ascii "$($_.FullName).sha256"
    Write-Host "$($_.Name)  $hash"
}

# Artefatos de release: nome sem espaços + SHA256SUMS.txt em dist\
$dist = Join-Path $repo 'dist'
New-Item -ItemType Directory -Force -Path $dist | Out-Null
$setup = Get-ChildItem $bundle -Filter ('*_' + $version + '_x64-setup.exe') | Select-Object -First 1
$final = Join-Path $dist ('DriveCentral-' + $version + '-x64-setup.exe')
Copy-Item $setup.FullName $final -Force
$finalHash = (Get-FileHash $final -Algorithm SHA256).Hash.ToLower()
# Final de linha LF: compatível com `sha256sum -c` (Linux/macOS/Git Bash).
[IO.File]::WriteAllText((Join-Path $dist 'SHA256SUMS.txt'), ($finalHash + '  DriveCentral-' + $version + '-x64-setup.exe' + "`n"))

Write-Host "Instalador em: $bundle"
Write-Host "Artefatos de release em: $dist"
