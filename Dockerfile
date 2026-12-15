# syntax=docker/dockerfile:1

# Imperium Clan Central : une image qui sert l'interface Angular et l'API Symfony (FrankenPHP),
# et qui fait aussi tourner le worker des plugins (même image, autre commande ; voir docker/compose.yaml).

ARG PHP_VERSION=8.4
ARG NODE_VERSION=24

# ---- Interface Angular (hôte Native Federation) ----
FROM node:${NODE_VERSION}-bookworm-slim AS frontend
WORKDIR /build
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY frontend/ ./
RUN npx ng build frontend --configuration production

# ---- Application PHP ----
FROM dunglas/frankenphp:1-php${PHP_VERSION}-alpine AS app

ARG APP_VERSION=dev
ENV APP_VERSION=${APP_VERSION} \
    APP_ENV=prod \
    APP_DEBUG=0 \
    COMPOSER_ALLOW_SUPERUSER=1 \
    # Volume persistant partagé par le serveur web et le worker : plugins installés et caches compilés
    # (un cache par jeu de plugins actifs, préchauffé par le worker avant chaque bascule).
    ICC_PLUGINS_DIR=/data/plugins \
    ICC_PLUGIN_DATA_DIR=/data/plugin-data \
    APP_CACHE_DIR=/data/cache \
    # Code d'installation (empreinte) tant que le premier administrateur n'est pas créé.
    ICC_SETUP_CODE_FILE=/data/setup-code \
    XDG_DATA_HOME=/data/caddy \
    XDG_CONFIG_HOME=/data/caddy-config

# Refuse une image de base dont le PHP est vulnérable (failles « PHP2Shell », corrigées en 8.4.27).
ARG PHP_MIN_VERSION=8.4.27
RUN php -r 'exit(version_compare(PHP_VERSION, getenv("PHP_MIN_VERSION"), ">=") ? 0 : 1);' \
    || { echo "PHP $(php -r 'echo PHP_VERSION;') trop ancien : $PHP_MIN_VERSION minimum. Reconstruisez avec --pull." >&2; exit 1; }

# gd : lecture des images par les plugins (ex. empreintes visuelles des doublons de la galerie des célébrités).
RUN install-php-extensions pdo_pgsql intl zip opcache gd \
    && apk add --no-cache curl libcap-utils \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php.ini $PHP_INI_DIR/conf.d/zz-icc.ini

# Outils facultatifs pour le plugin imperium.downloader (téléchargement de médias) : ffmpeg, yt-dlp et gallery-dl
# dans un environnement Python isolé. docker build --build-arg ICC_MEDIA_TOOLS=1 …
# yt-dlp change souvent (sites qui évoluent) : reconstruisez l'image régulièrement, avec --no-cache sur cette étape.
ARG ICC_MEDIA_TOOLS=0
RUN if [ "$ICC_MEDIA_TOOLS" = "1" ]; then \
        apk add --no-cache ffmpeg python3 \
        && python3 -m venv /opt/media-tools \
        && /opt/media-tools/bin/pip install --no-cache-dir --upgrade 'yt-dlp[default,curl-cffi]' gallery-dl \
        && ln -s /opt/media-tools/bin/yt-dlp /opt/media-tools/bin/gallery-dl /usr/local/bin/; \
    fi
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /app

COPY backend/composer.json backend/composer.lock backend/symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-progress --no-interaction

COPY backend/ ./
COPY --from=frontend /build/dist/frontend/browser/ ./public/
RUN composer dump-autoload --no-dev --classmap-authoritative \
    && mkdir -p /data var \
    && ln -s /data/.env.prod.local .env.prod.local \
    && chown -R www-data:www-data /data var \
    && setcap CAP_NET_BIND_SERVICE=+eip /usr/local/bin/frankenphp

COPY docker/Caddyfile /etc/frankenphp/Caddyfile
COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/icc-entrypoint

USER www-data
VOLUME /data
EXPOSE 80

HEALTHCHECK --interval=15s --timeout=5s --start-period=120s --retries=5 \
    CMD curl -fsS http://localhost/api/health > /dev/null || exit 1

ENTRYPOINT ["icc-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
