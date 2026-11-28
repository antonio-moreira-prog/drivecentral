# 07 — Build, instalação e atualização

## Distribuição
Gerar instalador Windows x64 do launcher Tauri. Distribuir imagens Docker versionadas e verificáveis; usuário final não deve precisar clonar repositório ou instalar PHP, Node, Composer, MySQL ou Rclone manualmente.

## Primeiro lançamento
- Instalador verifica Windows e arquitetura.
- Explica que Docker Desktop/WSL 2 é pré-requisito.
- Não instala Docker silenciosamente.
- Launcher valida engine, baixa imagens pinadas e mostra progresso.
- Inicializa dados e abre setup local.
- OAuth ocorre dentro do assistente após instalação.

## Atualização
- Versionar launcher e imagens.
- Fazer backup de banco/config antes de migrations.
- Preservar `%LOCALAPPDATA%\DriveCentral`.
- Rollback documentado.
- Nunca executar `docker compose down -v`.

## Assinatura
Documentar assinatura Authenticode como recomendação para distribuição ampla. Não prometer ausência de avisos SmartScreen para binário não assinado.

## Entregáveis
Instalador `.msi` ou `.exe`, guia de instalação em português, guia backup/restore, changelog, checksum SHA-256 e desinstalação com opção de preservar/apagar dados.
