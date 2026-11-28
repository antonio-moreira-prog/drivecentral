# Drive Central — Backup e restauração

## O que o backup contém

Arquivo `drivecentral-backup-AAAAMMDD-HHMMSS.zip` em `%LOCALAPPDATA%\DriveCentral\backups`:

| Item | Conteúdo |
|---|---|
| `database.sql` | Lista de arquivos (nome, tamanho, conta, caminho remoto), pastas virtuais, contas e administrador (senha com hash). |
| `rclone/rclone.conf` | Autorizações das contas Google, **criptografadas** (quando o Drive Central é iniciado pelo aplicativo). |
| `secrets/` | Chaves locais (APP_KEY e senhas internas do MySQL/Redis). |

**Não contém** o conteúdo dos arquivos — ele já está nas contas Google. O backup permite recuperar o *índice* que diz onde cada arquivo está.

> Trate o backup como algo sensível: junto com a senha do `rclone.conf` (guardada pelo Windows/DPAPI), ele dá acesso às contas conectadas.

## Quando os backups são feitos

- **Automático, diário** (12:30, enquanto o Drive Central estiver em execução), mantendo os 14 mais recentes.
- **Antes de atualizar**: na inicialização, se houver migrations de banco pendentes, um backup é feito antes de aplicá-las.
- **Manual**: botão **Fazer backup** no aplicativo.

Recomendação: copie periodicamente a pasta `backups` para um pendrive ou outro disco.

## Restaurar no mesmo computador

1. Inicie o Drive Central pelo aplicativo.
2. Abra o *Terminal* do Windows e liste os backups:
   ```powershell
   dir $env:LOCALAPPDATA\DriveCentral\backups
   ```
3. Restaure (substitua pelo nome do arquivo):
   ```powershell
   docker exec -it drivecentral-app-1 dc-artisan drivecentral:restore drivecentral-backup-20261128-123000.zip
   ```
   O comando pede que você digite `RESTAURAR`. Antes de substituir, ele faz um backup do estado atual.
4. No aplicativo, clique em **Parar** e depois em **Iniciar**.

## Restaurar em outro computador (ou outro usuário do Windows)

A senha do `rclone.conf` é protegida pelo DPAPI do usuário original e **não pode ser aberta em outro computador**. Por isso:

1. Instale o Drive Central no novo computador e clique em **Iniciar** uma vez; depois **Parar**.
2. Copie `secrets\*` do backup para `%LOCALAPPDATA%\DriveCentral\data\secrets\` **apenas se** quiser manter as senhas internas antigas (opcional).
3. Inicie e restaure o backup como na seção anterior.
4. Em **Contas Google**, as contas aparecerão com erro. Em cada uma, clique em **Reconectar** e autorize **a mesma conta Google** (com o mesmo Client OAuth da instalação original, se você usava um próprio). Os arquivos continuam no Google, no mesmo caminho, e voltam a ficar acessíveis.

## O que nunca acontece automaticamente

- Parar o Drive Central **não** apaga dados (`docker compose stop`).
- Atualizar **não** apaga dados.
- Desinstalar **não** apaga `%LOCALAPPDATA%\DriveCentral` nem o volume do banco.
- O launcher nunca executa `docker compose down -v` nem `docker system prune`.

## Apagar tudo (manual, irreversível)

Somente se você quiser remover o Drive Central completamente deste computador:

```powershell
docker compose -p drivecentral down          # remove containers (dados permanecem)
docker volume rm drivecentral-mysql          # APAGA o banco de dados
Remove-Item -Recurse $env:LOCALAPPDATA\DriveCentral   # APAGA autorizações, backups e logs
```

Os arquivos já enviados continuam nas contas Google, na pasta `DriveCentral`. Para revogar o acesso do aplicativo: <https://myaccount.google.com/permissions>.
