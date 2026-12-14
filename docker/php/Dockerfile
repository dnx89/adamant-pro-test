FROM php:8.4-fpm-alpine

RUN apk add --no-cache icu-libs libpq su-exec \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev postgresql-dev linux-headers \
    && docker-php-ext-install pdo_pgsql intl opcache \
    && pecl install xdebug \
    && docker-php-ext-enable xdebug \
    && apk del .build-deps

# Off unless XDEBUG_MODE says otherwise; with debug on, a session starts only when the request or
# the command asks for one (XDEBUG_SESSION cookie or XDEBUG_TRIGGER), and connects to the IDE on the host.
RUN printf 'xdebug.mode = off\nxdebug.start_with_request = trigger\nxdebug.client_host = host.docker.internal\nxdebug.client_port = 9003\n' \
    > /usr/local/etc/php/conf.d/zz-xdebug.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

WORKDIR /app

ENTRYPOINT ["entrypoint.sh"]
CMD ["php-fpm"]
