# Drive Central — Desenvolvimento, build e atualização

## Matriz de versões (fixadas)

| Componente | Versão | Onde |
|---|---|---|
| PHP | 8.5.13 (runtime `php:8.5.13-fpm-alpine3.24`; build `php:8.5.13-cli-trixie`) | `docker/Dockerfile` |
| Laravel | 13.44 | `composer.lock` |
| Inertia | 3.8 (Laravel) / 3.11 (Vue) | `composer.lock` / `package-lock.json` |
| Vue | 3.5 · UI: shadcn-vue (reka-ui) + Tailwind 4 | `package-lock.json` |
| MySQL | 8.4.13 LTS | `docker/compose.yaml` |
| Redis | 8.6.8 (alpine) | `docker/compose.yaml` |
| Nginx | 1.30.8 stable (alpine) | `docker/Dockerfile` |
| Rclone | v1.76.0 (SHA-256 verificado no build) | `docker/Dockerfile` |
| phpredis | 6.3.0 | `docker/Dockerfile` |
| Node (somente build) | 22.23.5 | `docker/Dockerfile` |
| Tauri | 2.12.7 (CLI 2.12.6), tauri-plugin-opener 2.7.3 | `launcher/` |
| Docker Desktop testado | 4.100.1 (Engine 29.9.3, Compose v5.7.1) | — |

Observação: a documentação original citava Vuetify; por decisão do responsável, foi mantido o shadcn-vue que já vinha no projeto.

## Arquitetura

```
Launcher (Tauri, Windows)
  └─ docker compose -p drivecentral (allowlist: up -d | stop | ps | logs --tail 200 | exec app backup)
       ├─ web        Nginx  → publica SOMENTE 127.0.0.1:8080
       ├─ app        PHP-FPM + Laravel (migrations no start)
       ├─ worker     fila "default": envios/exclusões no Google (rclone)
       ├─ oauth      fila "oauth": `rclone config create|update` + proxy filtrado → publica SOMENTE 127.0.0.1:53682
       ├─ scheduler  cotas (30 min), limpeza, backup diário
       ├─ mysql      rede interna, sem porta, sem internet
       ├─ redis      rede interna, sem porta, sem internet
       └─ init       gera segredos locais uma única vez (sem rede)
```

- Cada conta Google = um remote Rclone independente (`gdrive01`…`gdrive10`). **Não** há Rclone Union.
- O Laravel é a fonte da verdade: tabela `stored_files` guarda conta, caminho remoto (`DriveCentral/files/<2>/<uuid>`), nome original, tamanho, datas e estado.
- Distribuição: conta conectada com maior `livre − reservas em andamento − margem (256 MB)`, escolhida com `SELECT … FOR UPDATE`.
- Upload: navegador → partes de 8 MiB → staging privado (`/data/app/staging`) → job `TransferFileToDrive` → `rclone copyto` → confirmação com `rclone lsjson --stat`.
- Download: `rclone cat` transmitido ao navegador (sem buffer, `Content-Disposition: attachment`).

### Fluxo OAuth (por que funciona dentro do Docker)
O servidor de callback do Rclone escuta fixo em `127.0.0.1:53682` (não configurável — rclone#9083). O container `oauth` publica `127.0.0.1:53682` (Windows) → `53683` (container), onde o comando interno `drivecentral:oauth-proxy` encaminha para `127.0.0.1:53682` (Rclone). É o equivalente ao método oficial "SSH tunnel" de <https://rclone.org/remote_setup/>.

O proxy **só repassa** `GET /auth?state=<state>` e `GET /?state=<state>&…` com o `state` exato da sessão (comparação em tempo constante); qualquer outra requisição (outra aba, outro programa, favicon, pré-conexões) recebe 400 sem tocar no Rclone. Assim uma requisição indevida não interrompe mais a conexão. O Rclone ainda valida o `state` (defesa em profundidade), recebe o código, troca pelo token e grava direto no `rclone.conf` (`--no-output`): o token nunca passa pelo Laravel, pela saída padrão ou por logs.

### Reconectar
`rclone config update gdriveNN config_refresh_token=true config_is_local=true` renova o token do mesmo remote. Antes, uma cópia do `rclone.conf` (criptografado) é feita; depois do OAuth, `AccountIdentity` confirma que é a mesma conta Google (marcador `DriveCentral/accounts/<uuid>` ou, sem marcador, um arquivo conhecido com tamanho igual). Se não for, a cópia é restaurada. A mesma verificação roda em toda atualização de cota: uma conta cujo token passou a apontar para outra conta Google é marcada com erro e para de receber envios.

### Proteção do rclone.conf
1. O launcher gera uma senha aleatória (32 bytes) e a guarda com **DPAPI** (escopo do usuário) em `%LOCALAPPDATA%\DriveCentral\secrets\rclone-config.dpapi` (fora das pastas montadas nos containers).
2. Ao executar `docker compose`, a senha vai só no ambiente do processo filho e é entregue ao container como **Compose secret** (`/run/secrets/rclone_config_pass`).
3. O entrypoint executa `rclone config encryption set` (NaCl secretbox) e todas as chamadas usam `--password-command "cat /run/secrets/rclone_config_pass" --ask-password=false`.
4. Sem o launcher (modo desenvolvimento), o arquivo fica sem criptografia e um aviso é registrado.

## Rodar localmente (desenvolvimento)

### Só a aplicação Laravel (sem Docker)
```powershell
composer install; npm ci
copy .env.example .env; php artisan key:generate; php artisan migrate
composer run dev        # http://127.0.0.1:8000
php artisan test        # 77 testes (rclone simulado SOMENTE na suíte de testes)
```
Para conectar contas fora do Docker, instale o `rclone.exe` oficial e defina `DC_RCLONE_BINARY` no `.env`.

### Stack completa em Docker (como o usuário final)
```powershell
$env:DC_HOME = "$env:LOCALAPPDATA\DriveCentral"
docker compose -f docker/compose.yaml -f docker/compose.build.yaml build
# Sem launcher: a senha do rclone.conf fica vazia (sem criptografia)
$env:DC_RCLONE_CONFIG_PASS = ""
docker compose -f docker/compose.yaml up -d
```
Ou rode o launcher em modo dev: `cd launcher; npm ci; npx tauri dev` (exige `scripts\prepare-resources.ps1 -SkipImages` antes).

## Gerar o instalador Windows
```powershell
powershell -ExecutionPolicy Bypass -File launcher\scripts\build-release.ps1
```
Saída: `launcher\src-tauri\target\release\bundle\nsis\Drive Central_<versão>_x64-setup.exe` + `.sha256`.

O instalador (NSIS, por usuário, sem admin) contém o launcher, `compose.yaml`, `app.env` e as imagens `drivecentral/app` e `drivecentral/web` (`docker save`). MySQL e Redis são baixados do Docker Hub na primeira inicialização (versões fixadas).

### Assinatura (Authenticode)
O script assina automaticamente quando houver credencial:

```powershell
# Certificado instalado no repositório do Windows (OV/EV, token USB etc.):
$env:DC_SIGN_THUMBPRINT = "<impressão digital SHA-1 do certificado>"
# ou um serviço de assinatura (Azure Trusted Signing, SignPath...): %1 = arquivo
$env:DC_SIGN_COMMAND = "trusted-signing-cli -e <endpoint> -a <conta> -c <perfil> %1"
powershell -ExecutionPolicy Bypass -File launcher\scriptsuild-release.ps1
```

O script mostra o status da assinatura de cada `.exe`. Sem credencial, avisa e gera o instalador sem assinatura. O certificado precisa ser emitido para você/sua empresa por uma autoridade certificadora (validação de identidade); não há forma legítima de evitar o aviso do SmartScreen sem ele. Opções: certificado OV/EV de uma CA, Azure Trusted Signing (assinatura gerenciada, mensal) ou SignPath (gratuito para projetos open source).

### Tamanho do instalador
A imagem final usa Alpine e remove as ferramentas de compilação; Composer, Node e o código de testes ficam só nos estágios de build. O NSIS comprime as imagens embutidas.

## Atualizar uma instalação
1. Gere a nova versão aumentando `version` em `launcher/src-tauri/tauri.conf.json` (as imagens recebem a mesma tag).
2. O usuário instala o novo `setup.exe` por cima (dados em `%LOCALAPPDATA%\DriveCentral` não são tocados).
3. No **Iniciar**, o launcher carrega as novas imagens e o `up -d` recria os containers. O entrypoint faz backup automático se houver migrations pendentes e então aplica as migrations.
4. **Rollback:** reinstale o setup anterior. Se a versão nova aplicou migrations incompatíveis, restaure o backup `drivecentral-backup-*.zip` criado automaticamente (ver `BACKUP-E-RESTAURACAO.md`).

## Checklist de release (Release gate)
- [ ] `php artisan test`, `vendor/bin/phpstan`, `npm run types:check`, `npx vp check`, `cargo test` verdes.
- [ ] Windows limpo, sem PHP/Node/Composer: instalar Docker Desktop + setup, iniciar, criar admin.
- [ ] Conectar duas contas Google reais; enviar, distribuir, baixar e excluir arquivos.
- [ ] Reiniciar o Windows: dados e autorizações preservados.
- [ ] Revogar o acesso em myaccount.google.com/permissions: mensagem clara.
- [ ] Conferir que `logs\` e diagnósticos não contêm tokens.
