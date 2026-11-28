#!/usr/bin/env bash
# Executa "php artisan" com os segredos locais carregados (para docker exec).
# Não roda migrations nem altera o rclone.conf.
set -euo pipefail
export DC_ROLE=cli
exec drivecentral-entrypoint php artisan "$@"
