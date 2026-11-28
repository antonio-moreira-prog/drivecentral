# Prompt Claude Code — Drive Central Desktop Windows

Atue como engenheiro sênior full-stack e desktop. Implemente o Drive Central Desktop no repositório atual. Não entregue apenas plano ou telas simuladas.

## Antes de começar
Leia todos os Markdown deste pacote. Inspecione repositório, git status, ferramentas e versões. Consulte documentação oficial atual de Laravel, Inertia, Vue, Vuetify, Docker Desktop, Compose, Tauri 2 e Rclone. Valide compatibilidade real antes de fixar versões. Preserve código existente.

## Produto
Aplicativo pessoal Windows 10/11 x64. O usuário instala, abre launcher desktop com Iniciar, Parar, Abrir Drive Central e Diagnóstico. O launcher controla Docker Compose e abre `http://127.0.0.1:8080`. Usuário cria senha e conecta contas Google sem editar código, `.env` ou YAML.

## Stack
Laravel + Vue 3 + Inertia + Vuetify + MySQL + Redis + Rclone. Launcher Tauri 2 preferencialmente. Docker Desktop com WSL2 é pré-requisito. Não instalar Docker silenciosamente.

## Regras críticas
- Bind somente em 127.0.0.1; sem exposição pública.
- MySQL, Redis e Rclone sem portas publicadas no host.
- Dados persistentes em `%LOCALAPPDATA%\DriveCentral`, nunca na pasta de instalação.
- Parar serviços não apaga dados. Proibido `down -v` e `docker system prune` no fluxo normal.
- Não embutir tokens/segredos no binário ou repositório.
- Executar processos com argumentos separados, sem shell concatenado.
- Setup cria admin sem senha padrão.
- Launcher detecta Docker ausente/parado, Compose, porta ocupada, disco insuficiente e readiness.
- OAuth usa fluxo Rclone oficialmente suportado; não inventar endpoints nem simular sucesso.
- Conta logada no navegador não significa autorização automática.
- Compartilhamentos Desktop são locais; não habilitar túnel ou port-forward.
- Preservar possibilidade de modo VPS futuro sem duplicar regras de negócio.

## Fases
1. Auditar repositório e definir matriz de versões.
2. Implementar Laravel/Vue e funcionalidades do gerenciador.
3. Implementar RcloneRunner, quota, reservations, placement e jobs.
4. Implementar OAuth onboarding assistido; validar duas contas reais quando credenciais forem fornecidas.
5. Criar Compose Windows, volumes persistentes, healthchecks e entrypoint idempotente.
6. Criar launcher Tauri com estados, iniciar/parar/abrir/diagnóstico.
7. Implementar setup inicial e proteção de segredos.
8. Criar build/instalador, atualização e backup/restore.
9. Testar em Windows limpo sem ambiente de desenvolvimento.
10. Entregar guia final para usuário não técnico e relatório de release.

## Não faça
- Não duplicar o gerenciador de arquivos dentro do Tauri.
- Não exigir PHP, Node, Composer, MySQL ou Rclone instalados pelo usuário.
- Não versionar segredos.
- Não afirmar OAuth funcional sem teste.
- Não apagar dados ao parar, atualizar ou desinstalar por padrão.
- Não liberar links públicos externos no Desktop MVP.

## Aceitação
Usuário Windows sem conhecimento técnico instala Docker Desktop uma vez, instala Drive Central, abre launcher, clica Iniciar, cria senha, conecta contas Google, faz upload/download e para o sistema com segurança. Após reiniciar, dados e autorizações permanecem.

## Relatório
Informar implementado, versões, testes, passos de build, localização dos dados, fluxo OAuth validado, limitações e instruções de instalação. Diferenciar funcionalidades testadas de pendências que exigem contas reais.
