#!/usr/bin/env bash
# Gera os segredos locais UMA ÚNICA VEZ (nunca sobrescreve os existentes).
# Roda sem rede (network_mode: none).
set -euo pipefail

umask 077
DIR=/data/secrets
mkdir -p "$DIR"

random_token() {
    head -c 48 /dev/urandom | base64 | tr -d '/+=\n' | head -c 40
}

for name in db_password db_root_password redis_password; do
    if [ ! -s "$DIR/$name" ]; then
        random_token > "$DIR/$name"
        echo "Segredo criado: $name"
    fi
done

if [ ! -s "$DIR/app_key" ]; then
    printf 'base64:%s' "$(head -c 32 /dev/urandom | base64 | tr -d '\n')" > "$DIR/app_key"
    echo "Segredo criado: app_key"
fi

# Dono www-data (app/worker/oauth/scheduler), grupo mysql (999: lê as
# senhas do banco). Redis lê como root. Nenhum outro usuário tem acesso.
chown www-data:999 "$DIR"/*
chmod 0640 "$DIR"/*
chmod 0750 "$DIR"
chown www-data:999 "$DIR"

for name in app_key db_password db_root_password redis_password; do
    if [ ! -s "$DIR/$name" ]; then
        echo "ERRO: segredo $name vazio." >&2
        exit 1
    fi
done

# Pastas de dados: dono www-data, mesmo após atualização de imagem que mude
# o UID (ex.: Debian 33 -> Alpine 82). Só altera dono/permissão, nunca conteúdo.
for dir in /data/app /data/rclone /data/backups /data/logs; do
    if [ -d "$dir" ]; then
        chown -R www-data:www-data "$dir"
        find "$dir" -type d -exec chmod 0750 {} +
    fi
done
[ -f /data/rclone/rclone.conf ] && chmod 0600 /data/rclone/rclone.conf

echo "Segredos e permissões prontos."
