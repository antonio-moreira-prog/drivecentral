# Drive Central Desktop

Gerenciador pessoal de várias contas Google Drive, executado localmente no Windows. Soma o espaço das contas, distribui os envios automaticamente e mantém um índice local de onde cada arquivo está.

- **Usuário final:** [`docs/drive-central-desktop-windows/GUIA-DO-USUARIO.md`](docs/drive-central-desktop-windows/GUIA-DO-USUARIO.md)
- **Backup e restauração:** [`docs/drive-central-desktop-windows/BACKUP-E-RESTAURACAO.md`](docs/drive-central-desktop-windows/BACKUP-E-RESTAURACAO.md)
- **Desenvolvimento, build do instalador e atualização:** [`docs/drive-central-desktop-windows/DESENVOLVIMENTO-E-RELEASE.md`](docs/drive-central-desktop-windows/DESENVOLVIMENTO-E-RELEASE.md)
- **Notas de versão:** [`CHANGELOG.md`](CHANGELOG.md) · **Segurança:** [`SECURITY.md`](SECURITY.md)
- **Especificação original:** [`docs/drive-central-desktop-windows/README.md`](docs/drive-central-desktop-windows/README.md)

## Estrutura

| Pasta           | Conteúdo                                                                      |
| --------------- | ----------------------------------------------------------------------------- |
| `app/`          | Laravel: contas (OAuth via Rclone), distribuição, uploads, downloads, lixeira |
| `resources/js/` | Interface Vue 3 + Inertia + shadcn-vue                                        |
| `docker/`       | Dockerfile, Compose, Nginx, PHP e entrypoints                                 |
| `launcher/`     | Aplicativo inicializador Tauri 2 (Windows)                                    |
| `tests/`        | Testes Pest (Rclone simulado apenas nos testes)                               |
