# syntax=mirror.gcr.io/docker/dockerfile:1
# Laravel API image: PHP-FPM for `app`, and the same image runs `queue`, `scheduler`, `migrate` and `ssr` (shop pages, ADR 0154).
# Build from the repo root: docker build -f ops/docker/app/Dockerfile .
# Base images pinned by digest (refresh by hand in a PR).

FROM mirror.gcr.io/library/php:8.5-fpm-alpine@sha256:63f9ff562ce08e04f67ea19cf55d278e27a2995d0b452528f339627a74af2c7f AS base
# OPcache is built into PHP 8.5; only the other extensions are compiled here.
# apk upgrade: pick up Alpine security fixes released after the base image digest.
RUN set -eux; \
    apk upgrade --no-cache; \
    # icu-data-full: Alpine ships English ICU data only (icu-data-en); without it Node and PHP intl fall back to
    # English for nl-NL (decimal point instead of comma on the shop pages, ADR 0154).
    apk add --no-cache icu-libs icu-data-full libpq; \
    # Node runs the planner core for the AI-koppeling (ADR 0075); no npm, no packages.
    apk add --no-cache nodejs; \
    apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev postgresql-dev linux-headers; \
    docker-php-ext-install -j"$(nproc)" intl pcntl pdo_pgsql; \
    apk del .build-deps; \
    rm -rf /tmp/* /usr/src/php*
WORKDIR /var/www/html

# Inertia SSR server of the shop pages (ADR 0154): one bundled Node file, run by the `ssr` role of this image.
FROM mirror.gcr.io/library/node:24-alpine@sha256:0b019592717d952c939500c73f855a8441f7b6d0b9ad4b4cdcaf086c7de477c4 AS shop-ssr
WORKDIR /build
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY frontend/ ./
# With the website next to it (ADR 0196): its own part for the server, and the list of files that Laravel puts in the page.
RUN npx vite build --config vite.shop.config.ts && test -f dist-shop-ssr/ssr.mjs \
    && npm run build-website && test -f dist-website-ssr/website.mjs

FROM base AS vendor
COPY --from=mirror.gcr.io/library/composer:2@sha256:7300b1d7254fa3d1db0d6b30f006f7898fc768f28db6720607cb66e59566032f /usr/bin/composer /usr/bin/composer
ARG COMPOSER_PREFER=--prefer-dist
COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress ${COMPOSER_PREFER} --no-scripts --no-autoloader
COPY backend/ ./
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative \
    && rm -f bootstrap/cache/*.php

FROM base AS runtime
ARG APP_VERSION=0.0.0
ENV APP_ENV=production \
    APP_DEBUG=false \
    APP_VERSION=${APP_VERSION} \
    LOG_CHANNEL=stderr
COPY ops/docker/app/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY ops/docker/app/fpm.conf /usr/local/etc/php-fpm.d/zz-app.conf
COPY ops/docker/app/entrypoint.sh /usr/local/bin/app-entrypoint
COPY --from=vendor --chown=root:root /var/www/html /var/www/html
COPY --chown=root:root frontend/src/planner/kern /var/www/html/resources/planner/kern
COPY --from=shop-ssr --chown=root:root /build/dist-shop-ssr/ssr.mjs /build/dist-website-ssr/website.mjs /var/www/html/resources/shop-ssr/
COPY --from=shop-ssr --chown=root:root /build/dist-website/build/manifest.json /var/www/html/public/build/manifest.json
# Code is read-only for the runtime user; only storage/ and bootstrap/cache/ are writable.
RUN chmod 0755 /usr/local/bin/app-entrypoint \
    && chown -R www-data:www-data storage bootstrap/cache
USER www-data
EXPOSE 9000
ENTRYPOINT ["app-entrypoint"]
CMD ["app"]
