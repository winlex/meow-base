FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install \
    --ignore-platform-reqs \
    --no-dev \
    --no-interaction \
    --no-progress \
    --prefer-dist \
    --optimize-autoloader \
    --no-scripts

FROM composer:2 AS vendor-test
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install \
    --ignore-platform-reqs \
    --no-interaction \
    --no-progress \
    --prefer-dist \
    --optimize-autoloader \
    --no-scripts

FROM php:8.2-fpm-alpine AS base

RUN apk add --no-cache --virtual .build-deps $PHPIZE_DEPS \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql \
    && apk del --no-network .build-deps

WORKDIR /var/www/html

COPY . .
COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/zz-app.conf /usr/local/etc/php-fpm.d/zz-app.conf
COPY docker/php/docker-entrypoint.sh /usr/local/bin/app-entrypoint
RUN chmod +x /usr/local/bin/app-entrypoint \
    && chmod -R a+rX /var/www/html

FROM base AS runtime

COPY --from=vendor /app/vendor ./vendor

STOPSIGNAL SIGTERM
ENTRYPOINT ["app-entrypoint"]
CMD ["php-fpm", "-F"]

FROM base AS test

RUN set -eux; \
    missing=""; \
    php -m | grep -qi '^dom$' || missing="$missing dom"; \
    php -m | grep -qi '^xml$' || missing="$missing xml"; \
    php -m | grep -qi '^xmlwriter$' || missing="$missing xmlwriter"; \
    php -m | grep -qi '^mbstring$' || missing="$missing mbstring"; \
    if [ -n "$missing" ]; then \
        apk add --no-cache libxml2 oniguruma; \
        apk add --no-cache --virtual .test-build-deps $PHPIZE_DEPS libxml2-dev oniguruma-dev; \
        docker-php-ext-install -j"$(nproc)" $missing; \
        apk del --no-network .test-build-deps; \
    fi

COPY --from=vendor-test /app/vendor ./vendor

CMD ["vendor/bin/phpunit", "--configuration", "phpunit.xml", "--testdox"]
