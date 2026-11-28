# Política de segurança

## Versões com correções de segurança

| Versão | Suporte |
| ------ | ------- |
| 0.2.x  | ✅      |
| 0.1.x  | ❌      |

## Como relatar uma vulnerabilidade

Não abra uma issue pública. Use **Security → Report a vulnerability** neste repositório (relato privado do GitHub), descrevendo:

- versão do Drive Central e do Windows;
- passos para reproduzir;
- impacto esperado.

Nunca envie tokens, o arquivo `rclone.conf`, backups ou o conteúdo de `%LOCALAPPDATA%\DriveCentral` em um relato.

## Modelo de segurança (resumo)

- Uso local de um único usuário: os serviços escutam somente em `127.0.0.1`.
- Autorizações do Google ficam no `rclone.conf` criptografado; a senha é protegida pelo DPAPI do usuário do Windows.
- Programas executados pelo mesmo usuário do Windows conseguem, em princípio, acessar dados desse usuário: isso está fora do que o aplicativo pode impedir.

Detalhes em [`docs/drive-central-desktop-windows/DESENVOLVIMENTO-E-RELEASE.md`](docs/drive-central-desktop-windows/DESENVOLVIMENTO-E-RELEASE.md).
