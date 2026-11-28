# 04 — OAuth Google e Rclone no Desktop

## Princípio
Cada instalação tem tokens e remotes próprios. O navegador pode ter sessão Google ativa, mas o usuário precisa autorizar explicitamente o acesso.

## Fluxo desejado
1. Clicar `Adicionar conta Google`.
2. Iniciar fluxo OAuth oficialmente suportado pelo Rclone para um remote `gdrive01` ... `gdrive10`.
3. Abrir navegador padrão.
4. Usuário escolhe conta e concede permissões.
5. Callback/token é entregue ao Rclone de forma segura.
6. Validar com `rclone about remote: --json`.
7. Mostrar quota e estado da conta.

## Implementação obrigatória
Claude Code deve consultar a documentação atual do Rclone Google Drive e selecionar fluxo oficialmente suportado em ambiente Docker/headless. Avaliar `rclone config` com autorização headless e `rclone authorize` no Windows host, se compatível com a configuração OAuth escolhida. Não inventar endpoints OAuth nem implementar protocolo incompleto.

Não exigir edição manual de `rclone.conf`. Se fluxo totalmente integrado não for viável, criar assistente seguro com instruções claras e documentar a limitação. Não simular sucesso.

## Google Cloud
- Habilitar Drive API e configurar OAuth consent screen/client conforme política vigente.
- Verificar scopes, publicação, verificação e limitações de refresh token.
- Não assumir que modo Testing gera refresh token permanente.
- Não embutir client secret ou tokens no instalador.
- Distribuição a terceiros pode exigir publicação/verificação OAuth conforme scopes e política Google.

## Configuração Rclone
Salvar em `%LOCALAPPDATA%\DriveCentral\data\rclone\rclone.conf`.
Restringir acesso, nunca incluir em logs/diagnósticos. Considerar criptografia Rclone config e proteger senha com Windows Credential Manager/DPAPI; não guardar a senha ao lado do arquivo.
