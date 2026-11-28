# 03 — Docker Compose no Windows

## Pré-requisito
Docker Desktop com backend WSL 2. Detectar e orientar instalação oficial: https://docs.docker.com/desktop/setup/install/windows-install/

## Serviços
- `web`: Nginx, publica apenas `127.0.0.1:8080`.
- `app`: PHP/Laravel.
- `worker`: `php artisan queue:work redis --sleep=3 --tries=3 --timeout=3600`.
- `mysql`: MySQL 8.4.
- `redis`: Redis.
- `rclone`: CLI disponível apenas para app/worker; sem porta pública.

## Regras
- Imagens e versões pinadas; nunca `latest`.
- Healthchecks para MySQL, Redis e app.
- Rede Docker interna; só Nginx publica porta.
- Não publicar 3306, 6379 nem API do Rclone.
- Volumes persistentes em `%LOCALAPPDATA%\DriveCentral\data`.
- Testar paths com espaços e caracteres acentuados no nome do usuário Windows.
- Staging privado e sem acesso web direto.
- Launcher usa `--project-directory` fixo e Compose controlado.

## Configuração
Entrypoint cria `.env` local a partir de template e gera APP_KEY uma única vez. Não sobrescreve segredos existentes. `.env` nunca fica na pasta de instalação ou no Git.

## Uploads
Configurar limites coerentes em Nginx, PHP e Laravel. Upload passa por staging local e consome espaço em disco antes de chegar ao Drive. Exibir erro quando faltar espaço; não prometer upload ilimitado.

## Backup
Exportar dump MySQL e configuração Rclone protegidos. Restaurar somente com confirmação. Backup não inclui o conteúdo que já está no Google Drive.
