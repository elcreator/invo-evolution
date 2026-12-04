#!/usr/bin/env bash
# First start: wait for the database and run install.sh. Every start: FPM + nginx.
set -euo pipefail

if [ "${DB_TYPE:-mysql}" = mysql ]; then
    echo "Waiting for MySQL at ${DB_HOST:-127.0.0.1}..."
    db_up=0
    for _ in $(seq 1 60); do
        # MariaDB's client verifies the server certificate by default; MySQL's is self-signed.
        if mysqladmin ping -h"${DB_HOST:-127.0.0.1}" -u"${DB_USER:-evo}" -p"${DB_PASSWORD:-}" \
                --skip-ssl-verify-server-cert --silent 2>/dev/null; then
            db_up=1
            break
        fi
        sleep 2
    done
    [ "$db_up" = 1 ] || echo "MySQL at ${DB_HOST:-127.0.0.1} did not answer in 120 s, starting anyway." >&2
fi

if [ ! -f "$SITE_ROOT/.demo-installed" ] || [ "${REINSTALL_DEMO:-0}" = 1 ]; then
    /opt/evo-invo-demo/install.sh
    touch "$SITE_ROOT/.demo-installed"
elif [ ! -f "$NGINX_CONF" ]; then
    # A new container on an installed volume: only the nginx config is missing.
    php -d display_errors=stderr /opt/evo-invo-demo/lib/render-nginx.php "$SITE_ROOT/evolution/ng.inx" "${SITE_DOMAIN:-localhost}" \
        "$SITE_ROOT/evolution" "$SITE_ROOT/public_html" "/var/log/nginx/${SITE_DOMAIN:-localhost}" \
        "$PHP_BACKEND" "${TLS:-0}" > "$NGINX_CONF"
    mkdir -p "/var/log/nginx/${SITE_DOMAIN:-localhost}"
fi

php-fpm -D
exec nginx -g 'daemon off;'
