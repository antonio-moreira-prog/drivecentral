# Prepara os recursos empacotados no instalador do launcher:
#   - compose.yaml e app.env (configuração fixa dos serviços)
#   - imagens Docker do Drive Central (docker save) e checksum SHA-256
# Uso: powershell -ExecutionPolicy Bypass -File scripts\prepare-resources.ps1 [-SkipImages]
param([switch]$SkipImages)

$ErrorActionPreference = 'Stop'
$root = Resolve-Path (Join-Path $PSScriptRoot '..\..')
$res = Join-Path $PSScriptRoot '..\src-tauri\resources'
$conf = Get-Content (Join-Path $PSScriptRoot '..\src-tauri\tauri.conf.json') -Raw | ConvertFrom-Json
$version = $conf.version

New-Item -ItemType Directory -Force -Path $res, (Join-Path $res 'images') | Out-Null
Copy-Item (Join-Path $root 'docker\compose.yaml') (Join-Path $res 'compose.yaml') -Force
Copy-Item (Join-Path $root 'docker\app.env') (Join-Path $res 'app.env') -Force

if (-not $SkipImages) {
    $tar = Join-Path $res "images\drivecentral-images-$version.tar"
    Write-Host "Exportando imagens drivecentral/app:$version e drivecentral/web:$version ..."
    & docker image save --output $tar "drivecentral/app:$version" "drivecentral/web:$version"
    if ($LASTEXITCODE -ne 0) { throw "docker image save falhou" }
    $hash = (Get-FileHash $tar -Algorithm SHA256).Hash.ToLower()
    "$hash  drivecentral-images-$version.tar" | Out-File -Encoding ascii (Join-Path $res "images\drivecentral-images-$version.tar.sha256")
    Write-Host "Imagens: $tar ($hash)"
}
Write-Host "Recursos prontos em $res"
