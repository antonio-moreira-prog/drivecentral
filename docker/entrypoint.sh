#!/usr/bin/env bash
# Entrypoint dos containers app / worker / oauth / scheduler.
# Idempotente: nunca apaga dados nem regenera segredos.
set -euo pipefail

SECRETS=/data/secrets
ROLE="${DC_ROLE:-app}"

read_secret() {
    tr -d '\r\n' < "$SECRETS/$1"
}

for _ in $(seq 1 30); do
    [ -s "$SECRETS/app_key" ] && break
    sleep 1
done

if [ ! -s "$SECRETS/app_key" ]; then
    echo "ERRO: segredos locais não encontrados em $SECRETS." >&2
    exit 1
fi

# Atribuição separada do export: assim uma falha de leitura aborta (set -e).
APP_KEY="$(read_secret app_key)"
DB_PASSWORD="$(read_secret db_password)"
REDIS_PASSWORD="$(read_secret redis_password)"
export APP_KEY DB_PASSWORD REDIS_PASSWORD

if [ "$ROLE" = "cli" ]; then
    exec "$@"
fi

mkdir -p /data/app/staging /data/rclone /data/backups \
    storage/logs storage/framework/cache storage/framework/sessions storage/framework/views

# --- rclone.conf criptografado (senha vem do launcher, protegida por DPAPI) ---
RCLONE_CONF="${DC_RCLONE_CONFIG:-/data/rclone/rclone.conf}"
PASS_FILE="${DC_RCLONE_PASSWORD_FILE:-/run/secrets/rclone_config_pass}"

if [ "$ROLE" = "app" ]; then
    if [ -s "$PASS_FILE" ]; then
        [ -f "$RCLONE_CONF" ] || : > "$RCLONE_CONF"

        if grep -q "RCLONE_ENCRYPT_V0" "$RCLONE_CONF" 2>/dev/null; then
            if ! rclone --config "$RCLONE_CONF" --ask-password=false --password-command "cat $PASS_FILE" \
                config encryption check >/dev/null 2>&1; then
                echo "AVISO: rclone.conf está criptografado com outra senha. As contas precisarão ser reconectadas." >&2
            fi
        else
            echo "Criptografando rclone.conf..."
            RCLONE_PASSWORD_CHANGE=1 rclone --config "$RCLONE_CONF" --ask-password=false \
                --password-command "cat $PASS_FILE" config encryption set >/dev/null
        fi
    else
        echo "AVISO: sem senha do launcher; rclone.conf não será criptografado (modo desenvolvimento)." >&2
    fi

    php artisan drivecentral:backup --if-pending-migrations || echo "AVISO: backup pré-migração falhou." >&2
    php artisan migrate --force --no-interaction
    # Organiza no Google Drive os arquivos com nome/pasta reais (só enfileira).
    php artisan drivecentral:sync-remote-paths || echo "AVISO: não foi possível agendar a organização dos arquivos." >&2
    php artisan route:cache
    php artisan view:cache
fi

exec "$@"
