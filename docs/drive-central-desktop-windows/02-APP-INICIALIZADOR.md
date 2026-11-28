# 02 — Aplicativo inicializador Windows

## Objetivo
Launcher desktop simples com Iniciar, Parar, Abrir Drive Central e Diagnóstico. O usuário não precisa abrir PowerShell nem editar YAML.

## Tecnologia
Preferir Tauri 2. O launcher controla os serviços e abre o navegador padrão para a aplicação web local; não duplicar o gerenciador de arquivos dentro do Tauri.

## Tela
- Estado: Parado, Iniciando, Em execução, Parando ou Erro.
- Botões: Iniciar, Abrir Drive Central, Parar, Diagnóstico.
- Ação: Abrir pasta de dados.
- Versões do launcher e aplicação.
- Mensagens claras e relatório de diagnóstico sanitizado.

## Inicialização
1. Detectar Docker Desktop e engine acessível.
2. Verificar `docker compose version`.
3. Verificar espaço em disco e porta 8080.
4. Executar `docker compose up -d` com diretório/projeto fixos.
5. Aguardar readiness com timeout e progresso.
6. Abrir `http://127.0.0.1:8080`.
7. Em falha, exibir orientação e logs sanitizados.

## Parada
Executar `docker compose stop`. Nunca usar `down -v`, remover volumes ou executar `docker system prune`.

## Segurança
- Executar processos com executável e argumentos separados; sem concatenação de comandos.
- Não usar `cmd.exe /c` com texto concatenado.
- Allowlist de subcomandos Compose: `up -d`, `stop`, `ps`, `version` e logs limitados.
- URL de abertura fixa; sem URL arbitrária.
- Não oferecer terminal genérico nem mostrar segredos.
- Não iniciar no boot do Windows no MVP.
