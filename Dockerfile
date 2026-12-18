FROM composer:2.11.4@sha256:872f2298b722b665f5f3e6d8589d77fdc37f509da946e6835e59d08b86d0f9d6 AS composer
FROM php:8.5.13-fpm-alpine3.25@sha256:44e6e071a3462296c66f2ccb1f6fa05a4c089c303ecf69fd43ad0169e111c2ad AS php

RUN apk add --no-cache libpq \
    && apk add --no-cache --virtual .php-build-deps $PHPIZE_DEPS libpq-dev \
    && docker-php-ext-install -j4 pdo_pgsql pcntl \
    && apk del .php-build-deps \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
WORKDIR /var/www/html

FROM php AS tooling
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
RUN apk add --no-cache unzip git
COPY composer.json composer.lock ./

FROM tooling AS dev-deps
RUN --mount=type=cache,target=/root/.composer/cache composer install --no-scripts --no-autoloader --no-interaction --no-progress

FROM tooling AS prod-deps
RUN --mount=type=cache,target=/root/.composer/cache composer install --no-dev --no-scripts --no-autoloader --no-interaction --no-progress

FROM node:24.24.0-alpine3.25@sha256:deb5d6677935319519001805859a80efb24b45a7e9e291f574809f3b938eba6f AS frontend-deps
WORKDIR /app
COPY package.json package-lock.json ./
RUN --mount=type=cache,target=/root/.npm npm ci --no-audit --no-fund

FROM frontend-deps AS frontend
COPY resources resources
COPY vite.config.ts tsconfig.json ./
RUN npm run types:check && npm run build

FROM dev-deps AS checks
RUN apk add --no-cache openssl
COPY . .
RUN touch .env.testing && composer dump-autoload --optimize
CMD ["composer", "check"]

FROM prod-deps AS application
COPY app app
COPY artisan ./
COPY bootstrap bootstrap
COPY config config
COPY database database
COPY lang lang
COPY public public
COPY resources/views resources/views
COPY routes routes
COPY storage storage
RUN composer dump-autoload --no-dev --optimize

FROM php AS remote-worker
COPY docker/archive.sh /opt/farcheck/
COPY --from=application /var/www/html/vendor vendor
COPY app/Probe app/Probe
COPY app/Worker app/Worker
# The existing credentials volume is owned by Debian's www-data (33:33).
RUN apk add --no-cache --virtual .user-tools shadow \
    && groupmod -g 33 www-data \
    && usermod -u 33 -g www-data www-data \
    && apk del .user-tools \
    && install -d -m 0700 -o www-data -g www-data /var/lib/farcheck
USER www-data
ENTRYPOINT ["php", "app/Worker/remote.php"]

FROM nginx:stable-alpine@sha256:83cc137be6094da4a311e2882a048eb15d463ff06250f4c05dd611d27468bdce AS web
COPY docker/nginx/site.conf /etc/nginx/conf.d/default.conf
COPY docker/nginx/laravel.conf /etc/nginx/farcheck/laravel.conf
WORKDIR /var/www/html/public
COPY public ./
RUN rm index.php
COPY --from=frontend /app/public/build build

FROM php AS runtime
RUN apk add --no-cache postgresql17-client
COPY docker/init.php docker/start.sh docker/archive.sh /opt/farcheck/
COPY --from=application /var/www/html ./
COPY --from=frontend /app/public/build/manifest.json public/build/manifest.json
RUN chown -R www-data:www-data storage bootstrap/cache
