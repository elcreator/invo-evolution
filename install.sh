#!/usr/bin/env bash
#
# Evolution CMS + Phalcon INVO demo installer.
#
#   1. Evolution CMS (3.6.x by default) is installed into its own folder,
#      NEXT TO the public folder nginx serves - core/ never sits under the
#      web root. `artisan site:link` links the entry points into public_html.
#   2. nginx gets Evolution's ng.inx with its "outside the web root" lines.
#   3. aPhalcon (Phalcon inside Evolution CMS) is installed from Packagist.
#   4. The official Phalcon INVO app is fetched and installed as a CMS package:
#      its MVC app answers under /app/, and its home/about/contact screens plus
#      new docs, pricing and legal pages become documents managed in the CMS.
#
# Run as root on a Debian/Ubuntu-like host (or the image in docker/) that has
# PHP >= 8.4.1 with the phalcon, pdo_mysql (or pdo_sqlite), gd, zip, intl and
# mbstring extensions, PHP-FPM, nginx, Composer, git, unzip and curl.
#
# Everything is configured through environment variables:
#
#   SITE_ROOT=/var/www/invo        parent of both folders below
#   EVO_DIR=$SITE_ROOT/evolution   the CMS (not served)
#   PUBLIC_DIR=$SITE_ROOT/public_html   the web root (links + your own files)
#   EVO_REF=3.6.x                  branch or tag of evolution-cms/evolution
#   EVO_SRC=                       local Evolution checkout to use instead of the GitHub zip
#   INVO_REPO=https://github.com/phalcon/invo   INVO_REF=master   INVO_SRC= (local checkout)
#   DB_TYPE=mysql|sqlite  DB_HOST=127.0.0.1  DB_NAME=evo  DB_USER=evo  DB_PASSWORD=  DB_PREFIX=evo_
#   ADMIN_USER=admin  ADMIN_PASSWORD=(generated when empty)  ADMIN_EMAIL=admin@example.com
#   SITE_DOMAIN=localhost          nginx server_name (the host the site is opened with)
#   SITE_HOSTNAMES=                EVO_SITE_HOSTNAMES, e.g. localhost:8300 behind a published port
#   TLS=0|1  SSL_CERT=  SSL_KEY=   TLS=0 renders a plain HTTP server for a local demo
#   PHP_BACKEND=unix:/run/php/php8.4-fpm.sock   FPM socket or host:port
#   NGINX_CONF=/etc/nginx/conf.d/$SITE_DOMAIN.conf   (empty: do not touch nginx)
#   WEB_USER=www-data              owner of the site's writable folders
#   FORCE=0|1                      re-apply the demo pages/chunks/views over editors' changes
#
set -euo pipefail

here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)

SITE_ROOT=${SITE_ROOT:-/var/www/invo}
EVO_DIR=${EVO_DIR:-$SITE_ROOT/evolution}
PUBLIC_DIR=${PUBLIC_DIR:-$SITE_ROOT/public_html}
EVO_REF=${EVO_REF:-3.6.x}
EVO_SRC=${EVO_SRC:-}
EVO_ZIP=${EVO_ZIP:-https://github.com/evolution-cms/evolution/archive/refs/heads/$EVO_REF.zip}
INVO_REPO=${INVO_REPO:-https://github.com/phalcon/invo}
INVO_REF=${INVO_REF:-master}
INVO_SRC=${INVO_SRC:-}
APHALCON_VERSION=${APHALCON_VERSION:-^0.2.0}
DB_TYPE=${DB_TYPE:-mysql}
DB_HOST=${DB_HOST:-127.0.0.1}
DB_NAME=${DB_NAME:-evo}
DB_USER=${DB_USER:-evo}
DB_PASSWORD=${DB_PASSWORD:-}
DB_PREFIX=${DB_PREFIX:-evo_}
ADMIN_USER=${ADMIN_USER:-admin}
ADMIN_PASSWORD=${ADMIN_PASSWORD:-}
ADMIN_EMAIL=${ADMIN_EMAIL:-admin@example.com}
SITE_DOMAIN=${SITE_DOMAIN:-localhost}
SITE_HOSTNAMES=${SITE_HOSTNAMES:-}
TLS=${TLS:-0}
SSL_CERT=${SSL_CERT:-}
SSL_KEY=${SSL_KEY:-}
PHP_BACKEND=${PHP_BACKEND:-unix:/run/php/php8.4-fpm.sock}
NGINX_CONF=${NGINX_CONF-/etc/nginx/conf.d/$SITE_DOMAIN.conf}
LOG_DIR=${LOG_DIR:-/var/log/nginx/$SITE_DOMAIN}
WEB_USER=${WEB_USER:-www-data}
FORCE=${FORCE:-0}
COMPOSER=${COMPOSER_BIN:-composer}

PACKAGE_SLUG=phalcon-invo
PACKAGE_NAME=evo-demo/phalcon-invo

export COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_NO_INTERACTION=1 COMPOSER_MEMORY_LIMIT=-1

step() { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }
die() { printf '\033[1;31merror:\033[0m %s\n' "$*" >&2; exit 1; }
artisan() { (cd "$EVO_DIR/core" && php artisan "$@"); }

preflight() {
    step "Checking the host"
    php -r 'exit(version_compare(PHP_VERSION, "8.4.1", ">=") ? 0 : 1);' \
        || die "PHP >= 8.4.1 is required (found $(php -r 'echo PHP_VERSION;'))"
    php -m | grep -qi '^phalcon$' || die "the phalcon extension is not loaded (pie install phalcon/cphalcon, or install-php-extensions phalcon)"
    case "$DB_TYPE" in
        mysql) php -m | grep -qi '^pdo_mysql$' || die "pdo_mysql is not loaded" ;;
        sqlite) php -m | grep -qi '^pdo_sqlite$' || die "pdo_sqlite is not loaded" ;;
        *) die "DB_TYPE must be mysql or sqlite" ;;
    esac
    for tool in "$COMPOSER" git unzip curl; do
        command -v "$tool" >/dev/null || die "$tool is not installed"
    done
    if [ -n "$NGINX_CONF" ]; then
        command -v nginx >/dev/null || die "nginx is not installed (or set NGINX_CONF= to skip it)"
    fi
    if [ "$TLS" = 1 ] && { [ -z "$SSL_CERT" ] || [ -z "$SSL_KEY" ]; }; then
        die "TLS=1 needs SSL_CERT and SSL_KEY"
    fi
    case "$EVO_DIR/" in "$PUBLIC_DIR"/*) die "EVO_DIR must not be inside PUBLIC_DIR: the CMS lives next to it" ;; esac
    php -v | head -1
}

installed() { [ -f "$EVO_DIR/core/.install" ]; }

fetch_evolution() {
    if installed; then
        step "Evolution CMS is already installed in $EVO_DIR"
        return
    fi
    step "Fetching Evolution CMS ($EVO_REF) into $EVO_DIR"
    mkdir -p "$EVO_DIR"
    if [ -n "$EVO_SRC" ]; then
        tar -C "$EVO_SRC" --exclude=./.git --exclude=./tmp --exclude=./core/vendor -cf - . | tar -C "$EVO_DIR" -xf -
    else
        local tmp
        tmp=$(mktemp -d)
        curl -fsSL -o "$tmp/evo.zip" "$EVO_ZIP"
        unzip -q "$tmp/evo.zip" -d "$tmp/src"
        local top
        top=$(find "$tmp/src" -mindepth 1 -maxdepth 1 -type d | head -1)
        cp -a "$top/." "$EVO_DIR/"
        rm -rf "$tmp"
    fi
    # The branch archive carries no vendor tree.
    step "Installing the CMS's Composer dependencies"
    (cd "$EVO_DIR/core" && "$COMPOSER" install --no-dev --no-progress --prefer-dist)
}

install_evolution() {
    installed && return
    step "Installing Evolution CMS ($DB_TYPE)"
    if [ -z "$ADMIN_PASSWORD" ]; then
        ADMIN_PASSWORD=$(php -r 'echo bin2hex(random_bytes(6));')
        GENERATED_PASSWORD=1
    fi
    local args=(--typeInstall=1 --databaseType="$DB_TYPE" --tablePrefix="$DB_PREFIX"
        --cmsAdmin="$ADMIN_USER" --cmsAdminEmail="$ADMIN_EMAIL" --cmsPassword="$ADMIN_PASSWORD"
        --language=en --removeInstall=y --skipComposer=y)
    if [ "$DB_TYPE" = mysql ]; then
        args+=(--databaseServer="$DB_HOST" --database="$DB_NAME" --databaseUser="$DB_USER" --databasePassword="$DB_PASSWORD")
    else
        args+=(--database="$DB_NAME")
    fi
    (cd "$EVO_DIR/install" && php cli-install.php "${args[@]}")

}

# Behind a published port the CMS must know the host:port browsers use (links, CSRF referer check).
site_hostnames() {
    [ -n "$SITE_HOSTNAMES" ] || return 0
    local define="$EVO_DIR/core/custom/define.php"
    grep -qs "EVO_SITE_HOSTNAMES" "$define" && return 0
    [ -f "$define" ] || printf '<?php\n' > "$define"
    printf "defined('EVO_SITE_HOSTNAMES') || define('EVO_SITE_HOSTNAMES', '%s');\n" "$SITE_HOSTNAMES" >> "$define"
}

link_public() {
    step "Linking the entry points into $PUBLIC_DIR"
    mkdir -p "$PUBLIC_DIR"
    artisan site:link "$PUBLIC_DIR"
}

configure_nginx() {
    [ -n "$NGINX_CONF" ] || return 0
    step "nginx: $NGINX_CONF from ng.inx (CMS outside the web root, TLS=$TLS)"
    mkdir -p "$LOG_DIR" "$(dirname "$NGINX_CONF")"
    if [ ! -f "$EVO_DIR/ng.inx" ]; then
        # GitHub's branch archives leave ng.inx out (export-ignore); take it from the same ref.
        curl -fsSL -o "$EVO_DIR/ng.inx" "https://raw.githubusercontent.com/evolution-cms/evolution/$EVO_REF/ng.inx"
    fi
    php -d display_errors=stderr "$here/lib/render-nginx.php" "$EVO_DIR/ng.inx" "$SITE_DOMAIN" "$EVO_DIR" "$PUBLIC_DIR" "$LOG_DIR" \
        "$PHP_BACKEND" "$TLS" "$SSL_CERT" "$SSL_KEY" > "$NGINX_CONF.new"
    mv "$NGINX_CONF.new" "$NGINX_CONF"
    nginx -t
    if pgrep -x nginx >/dev/null; then
        nginx -s reload
    fi
}

install_aphalcon() {
    step "Installing aPhalcon ($APHALCON_VERSION)"
    artisan package:installrequire elcreator/aphalcon "$APHALCON_VERSION"
}

install_invo() {
    local package="$EVO_DIR/core/custom/packages/$PACKAGE_SLUG"
    step "Fetching INVO into $package/invo"
    mkdir -p "$package"
    tar -C "$here/package" --exclude=./vendor --exclude=./invo -cf - . | tar -C "$package" -xf -

    local src="$INVO_SRC" tmp=""
    if [ -z "$src" ]; then
        tmp=$(mktemp -d)
        git clone --quiet --depth 1 --branch "$INVO_REF" "$INVO_REPO" "$tmp/invo"
        src="$tmp/invo"
    fi
    rm -rf "$package/invo"
    mkdir -p "$package/invo/resources"
    cp -a "$src/src" "$src/themes" "$src/public" "$package/invo/"
    cp -a "$src/resources/migrations" "$package/invo/resources/"
    cp "$src/LICENSE" "$package/invo/LICENSE"
    [ -n "$tmp" ] && rm -rf "$tmp"

    step "Installing the $PACKAGE_NAME package"
    php "$here/lib/add-path-repository.php" "$EVO_DIR/core/custom/composer.json" "packages/$PACKAGE_SLUG"
    artisan package:installrequire "$PACKAGE_NAME" "*"

    step "Installing the INVO data and the pages around it"
    if [ "$FORCE" = 1 ]; then
        artisan invo:install --force
    else
        artisan invo:install
    fi
}

finish() {
    step "Permissions and caches"
    artisan cache:clear-full >/dev/null 2>&1 || true
    chown -R "$WEB_USER:$WEB_USER" "$EVO_DIR"
    if [ "$DB_TYPE" = sqlite ]; then
        chmod -R ug+rw "$EVO_DIR/core/database"
    fi
    local scheme=http port=""
    [ "$TLS" = 1 ] && scheme=https
    [ -n "$SITE_HOSTNAMES" ] && port=":${SITE_HOSTNAMES##*:}"
    [ "$port" = ":$SITE_DOMAIN" ] && port=""
    local url="$scheme://$SITE_DOMAIN$port"

    cat <<EOF

Done.
  Site:      $url/            (pages managed in the CMS, rendered by aPhalcon)
  Docs:      $url/docs
  INVO app:  $url/app/session/index   (demo / phalcon)
  Manager:   $url/manager/   ($ADMIN_USER${GENERATED_PASSWORD:+ / $ADMIN_PASSWORD})
  CMS:       $EVO_DIR
  Web root:  $PUBLIC_DIR
EOF
}

preflight
fetch_evolution
install_evolution
site_hostnames
link_public
configure_nginx
install_aphalcon
install_invo
finish
