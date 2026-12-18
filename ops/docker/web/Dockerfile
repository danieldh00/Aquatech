# syntax=mirror.gcr.io/docker/dockerfile:1
# Web image: nginx serves the built Vue SPA, forwards /api, /sanctum/csrf-cookie and /up to PHP-FPM (`app`)
# and everything that has not been converted yet to the old app (strangler bridge, see nginx.conf).
# Build from the repo root: docker build -f ops/docker/web/Dockerfile .
# Base images pinned by digest (refresh via Renovate or by hand in a PR).

FROM mirror.gcr.io/library/node:24-alpine@sha256:0b019592717d952c939500c73f855a8441f7b6d0b9ad4b4cdcaf086c7de477c4 AS build
WORKDIR /build
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY frontend/ ./
RUN npm run build-only
# The bridge only works with a build for base /app/ and assets in spa-assets/ (frontend/vite.config.ts).
RUN test -f dist/index.html && test -d dist/spa-assets \
    && grep -q '/app/spa-assets/' dist/index.html \
    || { echo "SPA-build hoort base /app/ en assetsDir spa-assets te gebruiken" >&2; exit 1; }
# The webshop's own files (/assets/), read from the storefront's ASSETS table (Melding: TAK-0184).
COPY hub/backend/src/webshop/ /repo/hub/backend/src/webshop/
COPY hub/frontend/shared/ /repo/hub/frontend/shared/
COPY ops/docker/web/shop-assets.mjs /repo/ops/docker/web/shop-assets.mjs
RUN node /repo/ops/docker/web/shop-assets.mjs /repo /build/shop-assets

FROM mirror.gcr.io/library/nginx:stable-alpine@sha256:f0727776f9401cbf050049551a438f4a5343b007220b14c9432af54a0bb9a849 AS runtime
# Pick up Alpine security fixes released after the base image digest.
RUN apk upgrade --no-cache \
    && rm -f /etc/nginx/conf.d/default.conf \
    && chown nginx:nginx /etc/nginx/conf.d
COPY ops/docker/web/nginx.conf /etc/nginx/nginx.conf
COPY ops/docker/web/spa-routes.conf ops/docker/web/spa-headers.conf ops/docker/web/planner-headers.conf ops/docker/web/laravel.conf ops/docker/web/laravel-fastcgi.conf ops/docker/web/old-app.conf ops/docker/web/shop-headers.conf /etc/nginx/
COPY ops/docker/web/templates/ /etc/nginx/templates/
# Config of the service `uitgang` (same image, own config, ADR 0059): the allowlisted way out of the stack.
COPY ops/docker/web/egress.conf /etc/nginx/egress.conf
COPY --from=build /build/dist /srv/app
COPY --from=build /build/shop-assets /srv/shop-assets
# The storefront's empty 404 for an unknown file: an empty file nginx serves with status 404 (nginx.conf).
RUN mkdir -p /srv/shop-empty && : > /srv/shop-empty/leeg
# The image's entrypoint renders templates/*.template into conf.d with these variables only, so
# nginx's own $variables are never touched. Defaults: the old app and PHP-FPM by their service names.
ENV NGINX_ENVSUBST_FILTER="^(OLD_APP_UPSTREAM|APP_UPSTREAM)$" \
    OLD_APP_UPSTREAM=aquatech:3300 \
    APP_UPSTREAM=hub-php:9000
# Unprivileged on a high port (TLS is done by the tunnel); writable paths are /tmp and conf.d only.
USER nginx
EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD wget -qO /dev/null http://127.0.0.1:8080/healthz || exit 1
