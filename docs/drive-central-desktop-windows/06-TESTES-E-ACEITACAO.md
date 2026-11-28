# 06 — Testes e critérios de aceite

## Launcher
- Docker ausente: instrução amigável e link oficial.
- Engine parado: instrução para iniciar Docker Desktop.
- Compose indisponível: diagnóstico.
- Porta 8080 ocupada: identificar e orientar resolução.
- Paths com espaços/acentos.
- Iniciar, readiness, abrir navegador e parar sem perda de dados.
- Falha de container gera logs sanitizados.
- Atualizar launcher preserva dados.

## Aplicação
- Setup inicial sem senha padrão.
- Login/logout.
- Dashboard e quotas.
- Conectar/desconectar remotes.
- Upload, download, pastas virtuais, lixeira e restauração.
- Compartilhamentos locais com expiração, senha e revogação.
- Aviso claro de que links não são externos no Desktop.
- Reiniciar Windows e verificar persistência.

## OAuth/Rclone
- Autorizar duas contas independentes.
- Reiniciar containers e confirmar refresh token.
- Revogar acesso no Google e confirmar erro claro.
- Testar quota, upload e download reais.
- Garantir que tokens não apareçam nos logs.

## Dados
- Parar/iniciar preserva dados.
- Atualização preserva dados.
- Backup/restore testados.
- Desinstalação preserva dados por padrão.

## Release gate
Testar em Windows limpo, sem PHP, Node, Composer ou ferramentas de desenvolvimento. Não publicar instalador até passar os testes. Declarar explicitamente versões Windows suportadas.
