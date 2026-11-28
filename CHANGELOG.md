# Changelog

Todas as mudanças relevantes do Drive Central Desktop são registradas aqui.

O formato segue [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/) e o projeto usa [Versionamento Semântico](https://semver.org/lang/pt-BR/). Enquanto a versão for `0.x`, pode haver mudanças incompatíveis entre versões menores.

## [Não lançado]

## [0.3.2] - 2026-11-28

### Alterado

- **Ícone do Drive Central atualizado para a nova paleta**: o executável, o instalador, a barra de tarefas e o favicon deixam o azul antigo e passam a usar o laranja `#f2762e` com os três discos em verde profundo `#071f1d`, a mesma marca da interface.

## [0.3.1] - 2026-11-28

### Alterado

- **Novo visual**: identidade própria com paleta clara e escura, tipografia editorial e hierarquia mais equilibrada no painel, no gerenciador de arquivos, nas telas de acesso e no launcher. A mudança é apenas visual: dados, contas e fluxos permanecem os mesmos da v0.3.0.

## [0.3.0] - 2026-11-28

### Adicionado

- **Nomes e pastas reais no Google Drive**: os arquivos enviados passam a ficar em `DriveCentral/<pasta>/<nome do arquivo>`, com o mesmo nome e a mesma estrutura de pastas do Drive Central. Renomear, mover, excluir ou restaurar também é refletido no Google, sem baixar ou reenviar o arquivo.
- Migração automática dos arquivos enviados até a v0.2.x (que ficaram com nome UUID): na primeira inicialização da v0.3.0 eles são organizados no Google, preservando dados, contas e arquivos.
- **Visualizar arquivos** no aplicativo (imagens, PDF, vídeo, áudio e texto) e **abrir no Google Drive** na conta correta.

### Corrigido

- Build de release: o instalador podia levar imagens de versões anteriores que sobravam no diretório de build.

## [0.2.1] - 2026-11-28

### Corrigido

- Backups (diário, manual e o automático antes de atualizações) falhavam na imagem Alpine: o cliente MariaDB não tinha o plugin de autenticação `caching_sha2_password` do MySQL 8.4. O build agora instala o plugin e confere a presença dele.

## [0.2.0] - 2026-11-28

### Adicionado

- **Busca** em todas as contas Google: nomes e pastas dos arquivos que já existiam no Drive (com conta e caminho, abrindo o arquivo ou a pasta no navegador) e dos arquivos enviados pelo Drive Central. Ignora maiúsculas, acentos e ordem das palavras.
- Índice de busca local montado em segundo plano após conectar/reconectar e atualizado a cada 24 h; botão **Atualizar índice**.

### Alterado

- Permissão OAuth passa a incluir `drive.metadata.readonly` (somente leitura de nomes e pastas) além de `drive.file`. O conteúdo dos arquivos antigos continua inacessível. Contas conectadas antes desta versão liberam a busca com **Reconectar**.

## [0.1.0] - 2026-11-28

Primeira versão pública.

### Adicionado

- Aplicativo inicializador para Windows (Tauri 2) com **Iniciar**, **Abrir**, **Parar**, **Diagnóstico**, **Backup** e **Abrir pasta de dados**; abre o Docker Desktop automaticamente e detecta Docker ausente, porta ocupada e falta de disco.
- Assistente de primeiro acesso que cria o administrador único (sem senha padrão e sem cadastro público); login e verificação em duas etapas opcional.
- Conexão de contas Google pelo fluxo OAuth oficial do Rclone, com permissão mínima `drive.file` (o app só enxerga os arquivos que ele mesmo criou).
- **Reconectar** conta com autorização revogada ou expirada, com verificação de identidade: se outra conta Google for autorizada, nada é alterado.
- Painel com espaço total, usado e livre somado de até 10 contas.
- Distribuição automática dos envios para a conta com mais espaço disponível, considerando envios em andamento e margem de segurança.
- Gerenciador de arquivos: envio em partes com progresso e retomada, download, pastas virtuais, renomear, mover, lixeira e exclusão definitiva.
- Backup local diário (banco + configuração), backup automático antes de atualizações, restauração e recuperação da senha do administrador.
- Instalador NSIS por usuário (sem administrador) com as imagens Docker embutidas e checksum SHA-256.

### Segurança

- Serviços acessíveis apenas em `127.0.0.1`; MySQL e Redis sem portas publicadas e sem acesso à internet.
- Proteção contra DNS rebinding (Host validado no Nginx e no Laravel).
- `rclone.conf` criptografado; a senha é gerada pelo aplicativo e protegida pelo Windows (DPAPI).
- Tokens do Google nunca passam pelo Laravel nem aparecem em logs ou diagnósticos.
- Callback OAuth protegido por um encaminhador que só aceita o `state` da conexão em andamento.
- Processos executados com argumentos separados, sem shell; nomes de arquivo nunca usados como caminho remoto.

[Não lançado]: https://github.com/antonio-moreira-prog/drivecentral/compare/v0.3.2...HEAD
[0.3.2]: https://github.com/antonio-moreira-prog/drivecentral/compare/v0.3.1...v0.3.2
[0.3.1]: https://github.com/antonio-moreira-prog/drivecentral/compare/v0.3.0...v0.3.1
[0.3.0]: https://github.com/antonio-moreira-prog/drivecentral/compare/v0.2.1...v0.3.0
[0.2.1]: https://github.com/antonio-moreira-prog/drivecentral/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/antonio-moreira-prog/drivecentral/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/antonio-moreira-prog/drivecentral/releases/tag/v0.1.0
