# 05 — Segurança, privacidade e dados

## Privacidade
Local-first. Sem conta central do fornecedor ou telemetria de conteúdo. Cada usuário controla senha, banco, remotes e tokens.

## Rede
- Bind somente em `127.0.0.1`.
- MySQL, Redis e Rclone sem portas publicadas.
- Sem UPnP, túnel ou firewall inbound.
- Compartilhamento Desktop é local; links não são acessíveis pela internet por padrão.
- Outros processos/malware no mesmo computador ainda podem tentar acessar serviços locais.

## Credenciais
- Senha do administrador com hash Laravel.
- Tokens Rclone em diretório local protegido.
- Proteger segredo de desbloqueio via DPAPI/Credential Manager quando viável.
- Nunca incluir `.env`, `rclone.conf`, dumps ou tokens em logs/instalador.
- APP_KEY persistente; não regenerar em cada inicialização.

## Desinstalação
Desinstalar não apaga dados. Oferecer ação separada `Remover todos os dados`, com confirmação explícita. Atualizações preservam volumes. Nunca usar `docker compose down -v` no fluxo normal.

## Compartilhamento
Compartilhamento mediado pelo app funciona enquanto o Drive Central está ativo. Como o app escuta somente localhost, os links só funcionam na máquina local. Para links externos, usar VPS ou projetar relay/túnel separado, com consentimento e controles próprios.

## Arquivos
Paths remotos UUID gerados pelo servidor; staging fora do webroot; validar tamanho e nome; lixeira antes da exclusão permanente. Backup de banco/config não substitui redundância dos arquivos no Drive.
