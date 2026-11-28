# Drive Central — Guia do usuário (Windows)

## 1. O que você precisa

- Windows 10 ou 11, 64 bits, com virtualização ativada.
- **Docker Desktop** instalado (uma única vez): <https://docs.docker.com/desktop/setup/install/windows-install/>.
  Na primeira abertura, aceite os termos do Docker Desktop.
- Internet (para falar com o Google e, na primeira vez, baixar MySQL e Redis).
- Pelo menos 2 GB livres no disco **C:** (os envios passam por uma pasta temporária local antes de irem ao Google).

## 2. Instalar

1. Execute `Drive Central_0.1.0_x64-setup.exe`.
   O instalador é **por usuário** (não pede administrador).
   Confira o SHA-256 publicado junto com o instalador (`Get-FileHash .\Drive*.exe`).
   Se a versão não estiver assinada digitalmente, o Windows SmartScreen avisa “Editor desconhecido”: clique em *Mais informações → Executar assim mesmo* somente se o SHA-256 conferir.
2. Abra **Drive Central** pelo menu Iniciar.

## 3. Usar no dia a dia

| Botão | O que faz |
|---|---|
| **Iniciar Drive Central** | Verifica o Docker, inicia os serviços, aguarda ficarem prontos e abre o navegador em `http://127.0.0.1:8080`. Se o Docker Desktop estiver fechado, ele é aberto automaticamente. |
| **Abrir Drive Central** | Abre a interface no navegador. |
| **Parar Drive Central** | Pausa os serviços. **Nenhum dado é apagado.** |
| **Diagnóstico** | Mostra e salva um relatório (sem senhas ou tokens) em `%LOCALAPPDATA%\DriveCentral\logs`. |
| **Fazer backup** | Salva banco e configuração em `%LOCALAPPDATA%\DriveCentral\backups`. |
| **Abrir pasta de dados** | Abre `%LOCALAPPDATA%\DriveCentral`. |

### Primeiro acesso
Na primeira vez, o navegador mostra **Configuração inicial**: informe nome, e-mail e uma senha (mínimo 10 caracteres com letras e números). Não existe senha padrão.

### Conectar contas Google
1. Menu **Contas Google → Adicionar conta Google**.
2. Clique em **Continuar para o Google**. Uma janela do Google abre.
3. Escolha a conta e clique em **Permitir**. Mesmo que você já esteja logado no navegador, o Google sempre pede a sua autorização.
4. Volte ao Drive Central: a conta aparece com o espaço disponível.

Permissões pedidas:
- **Arquivos criados pelo Drive Central** (`drive.file`): o app só lê, altera e apaga o que ele mesmo enviou.
- **Ver os nomes e pastas dos seus arquivos** (`drive.metadata.readonly`): usada só pela **Busca**, para mostrar em qual conta e pasta está cada arquivo que você já tinha no Drive. O app **não** consegue abrir, baixar, alterar nem apagar esses arquivos.

Como essa segunda permissão é classificada pelo Google como "restrita", a tela do Google pode avisar que **o app não foi verificado**. Para uso pessoal, clique em **Avançado → Acessar Drive Central (não seguro)** e continue.

Repita para cada conta (até 10). A mesma conta Google não pode ser conectada duas vezes.

### Reconectar uma conta
Se o Google revogar ou expirar a autorização (o cartão da conta fica vermelho), clique em **Reconectar** no cartão (ou no menu ⋯ da conta) e autorize **a mesma conta Google**. O Drive Central confere a identidade da conta antes de aceitar; se outra conta for escolhida, nada é alterado. Os arquivos continuam onde estavam e voltam a ficar acessíveis.

### Buscar arquivos
Menu **Buscar**: digite parte do nome (ex.: `prova`). Maiúsculas, acentos e ordem das palavras não importam. O resultado mostra:
- **No Google Drive**: arquivos e pastas que já existiam nas contas, com a conta e o caminho (ex.: *Meu Drive › Escola › 2024*). **Pasta** abre no navegador a pasta onde o item está; **Abrir** abre o próprio arquivo (na conta certa, se você estiver logado nela no navegador).
- **Enviados pelo Drive Central**: arquivos enviados pelo app, com a pasta do Drive Central onde estão.

A busca usa um índice local montado logo após conectar a conta e atualizado automaticamente uma vez por dia (com o computador ligado). Para atualizar na hora, clique em **Atualizar índice**. Se você conectou a conta antes desta função existir, use **Contas Google → Reconectar** nela uma vez para liberar a busca dos arquivos antigos (nada do que já foi enviado é perdido).

### Enviar, baixar e organizar
- **Arquivos → Enviar arquivos** (ou arraste arquivos para a página). Cada arquivo vai inteiro para a conta com mais espaço livre naquele momento; a coluna *Conta* mostra onde ficou.
- Clique no nome de um arquivo para **baixar**.
- **Nova pasta**, **Renomear** e **Mover para…** são instantâneos: as pastas existem só no Drive Central.
- **Mover para a lixeira** não apaga do Google. Na **Lixeira**, *Excluir* apaga definitivamente da conta Google (sem passar pela lixeira do Google, para liberar o espaço).

## 4. Usar seu próprio Client OAuth (recomendado para uso contínuo)

Sem configuração, o Rclone usa o client padrão dele, compartilhado com muitos usuários e sujeito a limites. Para criar o seu:

1. Acesse <https://console.cloud.google.com/>, crie um projeto (ex.: “Drive Central pessoal”).
2. **APIs e serviços → Biblioteca →** ative **Google Drive API**.
3. **Tela de consentimento OAuth / Google Auth Platform:** tipo *Externo*, preencha nome e e-mail. Em *Público-alvo*, clique em **Publicar app** (status **Em produção**).
   - **Importante:** em modo *Teste*, o Google expira a autorização em 7 dias e as contas param de funcionar.
   - `drive.file` não é sensível. `drive.metadata.readonly` (usado pela Busca) é restrito: sem verificação o Google mostra o aviso de app não verificado e limita a 100 usuários, o que não afeta o uso pessoal.
4. **Credenciais → Criar credenciais → ID do cliente OAuth →** tipo **App para computador**.
5. Copie o *Client ID* e o *Client secret* para **Contas Google → Avançado** no Drive Central e salve.
6. Faça isso **antes** de conectar as contas. Com `drive.file`, cada client só enxerga os arquivos que ele mesmo criou: não troque de client depois de enviar arquivos.

## 5. Onde ficam os dados

`%LOCALAPPDATA%\DriveCentral\` (ex.: `C:\Users\<você>\AppData\Local\DriveCentral`)

| Pasta | Conteúdo |
|---|---|
| `data\rclone\rclone.conf` | Autorizações Google (criptografado). |
| `data\secrets\` | Chaves locais geradas na primeira execução. |
| `secrets\rclone-config.dpapi` | Senha do `rclone.conf`, protegida pelo Windows (DPAPI) para o seu usuário. |
| `data\app\staging\` | Arquivos temporários de envio (somem após irem ao Google). |
| `data\redis\` | Fila de tarefas. |
| `backups\` | Backups automáticos (diários) e manuais. |
| `logs\` | Logs da aplicação e relatórios de diagnóstico. |
| Volume Docker `drivecentral-mysql` | Banco de dados (lista de arquivos, pastas e contas). |

A pasta de instalação do programa não contém dados pessoais. Desinstalar não apaga esta pasta.

## 6. Problemas comuns

| Mensagem | O que fazer |
|---|---|
| Docker Desktop não encontrado | Instale pelo link oficial e abra o Drive Central de novo. |
| Docker Desktop não ficou pronto | Abra o Docker Desktop manualmente, aguarde “Engine running”, aceite os termos se pedido e clique em Iniciar. |
| Porta 8080 / 53682 em uso | Feche o programa que usa a porta (outro servidor local, outro Rclone) ou reinicie o computador. |
| Conta com “autorização revogada ou expirada” | Clique em **Reconectar** no cartão da conta. Se acontecer de novo em ~7 dias, seu Client OAuth está em modo Teste (seção 4). |
| “A autorização atual não corresponde a esta conta” | O token passou a apontar para outra conta Google (ou o Client OAuth mudou). Use **Reconectar** escolhendo a conta correta. |
| Esqueci a senha | Veja “Recuperar acesso” abaixo. |

### Recuperar acesso (esqueci a senha)
Com o Drive Central em execução, abra o *Terminal* do Windows e rode:

```powershell
docker exec -it drivecentral-app-1 dc-artisan drivecentral:reset-password
```

Isso só funciona no próprio computador e para o usuário do Windows que tem acesso ao Docker.

## 7. Limitações conhecidas

- Funciona somente enquanto o computador estiver ligado e o Drive Central iniciado.
- Acesso apenas neste computador (`127.0.0.1`); não há acesso pela internet nem por outros dispositivos.
- Cada arquivo fica inteiro em uma conta: o maior arquivo possível é limitado pelo espaço livre da conta com mais espaço (e por padrão a 20 GB).
- Envios grandes ocupam temporariamente o mesmo tamanho no disco local.
- O backup protege a lista de arquivos e as autorizações, **não** o conteúdo que está no Google Drive.
- A senha do `rclone.conf` é protegida pelo DPAPI do seu usuário do Windows: programas executados pelo mesmo usuário conseguiriam abri-la (limite inerente ao DPAPI).
