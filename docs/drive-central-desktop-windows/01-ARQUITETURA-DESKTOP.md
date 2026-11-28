# 01 — Arquitetura Desktop Windows

## Decisão
Manter Laravel + Vue + Inertia + Vuetify como aplicação principal e adicionar um launcher desktop Windows. O launcher controla Docker Compose e abre a interface local.

## Stack
- Laravel em versão estável compatível; PHP 8.3+.
- Vue 3 + Inertia + Vuetify.
- MySQL 8.4, Redis e Rclone.
- Docker Compose v2.
- Tauri 2 para launcher Windows; instalador MSI/EXE conforme suporte oficial.
- Confirmar compatibilidade de versões antes de fixá-las.

## Diagrama
Launcher Tauri -> Docker Desktop/Compose -> containers Laravel, worker, MySQL, Redis e Rclone.
Launcher consulta `http://127.0.0.1:8080/health/ready`, inicia/paralisa a stack e abre o navegador padrão.

## Rede
- Publicar somente `127.0.0.1:8080:8080`.
- MySQL, Redis e Rclone sem portas publicadas no host.
- Não expor API/RC do Rclone.
- Não habilitar túnel, port-forward ou acesso remoto automaticamente.

## Dados persistentes
Pasta `%LOCALAPPDATA%\DriveCentral\`:
- `data\mysql\`
- `data\rclone\rclone.conf`
- `data\app\` para storage/staging
- `backups\`
- `logs\`

Dados nunca ficam na pasta de instalação. Atualizações não podem apagá-los.

## Primeiro uso
1. Usuário instala Drive Central e Docker Desktop.
2. Launcher verifica Windows, Docker Engine, Compose, espaço e porta.
3. Launcher sobe serviços e aguarda healthchecks.
4. Abre `/setup` local.
5. Assistente cria administrador sem senha padrão.
6. Usuário conecta contas Google pelo fluxo OAuth guiado.

## Modos
Mesma aplicação Laravel nos modos Desktop e VPS. Só infraestrutura/configuração de deploy muda; não duplicar regras de negócio.
