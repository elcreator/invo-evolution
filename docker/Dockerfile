# A host for install.sh: PHP 8.4 FPM with Phalcon 5, nginx and Composer.
# The site itself is installed by install.sh on the first start (see entrypoint.sh),
# into a volume, the way it would be installed on a server.
ARG PHP_VERSION=8.4
FROM php:${PHP_VERSION}-fpm

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
# phalcon is compiled from source: this layer takes a few minutes.
RUN install-php-extensions phalcon pdo_mysql pdo_sqlite gd zip intl exif bcmath opcache \
    && apt-get update \
    && apt-get install -y --no-install-recommends nginx git unzip curl procps mariadb-client \
    && rm -rf /var/lib/apt/lists/* /etc/nginx/sites-enabled/default

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN { echo 'memory_limit=512M'; echo 'upload_max_filesize=64M'; echo 'post_max_size=64M'; echo 'expose_php=Off'; } \
        > /usr/local/etc/php/conf.d/90-site.ini \
    && sed -i 's/^listen = .*/listen = 127.0.0.1:9000/' /usr/local/etc/php-fpm.d/zz-docker.conf

COPY . /opt/evo-invo-demo
RUN chmod +x /opt/evo-invo-demo/install.sh /opt/evo-invo-demo/docker/entrypoint.sh

ENV SITE_ROOT=/var/www/invo \
    PHP_BACKEND=127.0.0.1:9000 \
    NGINX_CONF=/etc/nginx/conf.d/site.conf

EXPOSE 80
ENTRYPOINT ["/opt/evo-invo-demo/docker/entrypoint.sh"]
