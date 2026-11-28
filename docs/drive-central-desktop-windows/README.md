# Drive Central Desktop — Windows

Aplicativo local para Windows 10/11 x64. O usuário instala o launcher, clica em Iniciar, cria sua senha e conecta suas próprias contas Google Drive sem editar código, `.env` ou YAML.

## Experiência
- Launcher desktop com Iniciar, Parar, Abrir Drive Central e Diagnóstico.
- Interface web local em `http://127.0.0.1:8080`.
- Laravel + Vue/Inertia + Vuetify.
- Docker Compose: app, worker, MySQL, Redis e Rclone.
- Dados persistentes em `%LOCALAPPDATA%\DriveCentral`.
- Cada computador mantém banco, tokens e remotes próprios.

## Documentos
1. `01-ARQUITETURA-DESKTOP.md`
2. `02-APP-INICIALIZADOR.md`
3. `03-DOCKER-WINDOWS.md`
4. `04-OAUTH-RCLONE.md`
5. `05-SEGURANCA-E-DADOS.md`
6. `06-TESTES-E-ACEITACAO.md`
7. `07-BUILD-INSTALACAO-ATUALIZACAO.md`
8. `08-PROMPT-CLAUDE-CODE.md`

## Pré-requisitos
Windows 10/11 64-bit, virtualização habilitada e Docker Desktop com WSL 2. O launcher deve detectar e orientar a instalação; não instalar Docker silenciosamente.

## Limitação importante
O aplicativo funciona enquanto o computador estiver ligado e os serviços ativos. O modo Desktop não expõe portas à internet. Links de compartilhamento mediados pelo aplicativo são locais e não funcionam externamente por padrão.
