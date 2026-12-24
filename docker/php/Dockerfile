# ---------------------------------------------------------------------------
# Composer dependencies, shared by the production image below.
# ---------------------------------------------------------------------------
FROM composer:2 AS composer

WORKDIR /var/www/html

# Lock the dependency layer: only re-resolve when the manifests change.
# ext-pcntl (required by laravel/horizon) is CLI-only and exists in neither
# this build stage nor php-fpm — it matters only if queue workers ever run,
# and the runtime platform check generated below is version-only anyway.
COPY apps/api/composer.json apps/api/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --ignore-platform-req=ext-pcntl

COPY apps/api/ ./

# Scripts stay off: package discovery needs a booted app (APP_KEY, DB) that
# does not exist at build time — Laravel builds its manifests on first use
# instead, from the www-data-owned bootstrap/cache seeded below.
RUN composer dump-autoload --optimize --no-scripts

# ---------------------------------------------------------------------------
# Print sheet stylesheet (resources/css/print.css → public/build). Vite inlines
# the sheet fonts as data URIs because the PDF renderer embeds this CSS into
# the HTML and must never fetch assets over the network (Gotenberg cannot
# reach APP_URL). public/build is gitignored, so the artifact is built here
# instead of being copied from the host.
# ---------------------------------------------------------------------------
FROM node:22-alpine AS print-assets

WORKDIR /var/www/html

COPY apps/api/package.json apps/api/package-lock.json ./
RUN npm ci

# Full tree, not just resources/: print.css's @source directives scan
# Modules/**/resources/views — without them Tailwind drops every utility used
# only by the module sheets and prod styling diverges from a local build.
COPY apps/api/ ./
RUN npm run build

# ---------------------------------------------------------------------------
# Production stage (docker-compose.prod.yml: target: production): php-fpm with
# the code baked in — no source bind-mount, OPcache serving immutable code.
# ---------------------------------------------------------------------------
FROM php:8.4-fpm-alpine AS production

RUN apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        libzip-dev libpng-dev libjpeg-turbo-dev libwebp-dev freetype-dev \
        postgresql-dev icu-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql zip gd intl opcache pcntl \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk add --no-cache \
        libzip libpng libjpeg-turbo libwebp freetype icu-libs postgresql-libs \
    && apk del .build-deps

WORKDIR /var/www/html

COPY --from=composer /var/www/html /var/www/html

# Seed the runtime skeleton: uploads live on a named volume (Docker copies this
# ownership into a fresh volume), framework caches are written at boot.
RUN mkdir -p \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/testing \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

# PRINT_LOGO branding for the PDF print sheets, baked onto the public disk so
# a fresh api_storage volume starts with it (the .dockerignore excludes the
# dev copy under apps/api/storage; the repo-root "Sample Logo.png" — the only
# root-level *Logo*.png — is the source).
COPY --chown=www-data:www-data *Logo*.png storage/app/public/logo.png

# Built print stylesheet the sheets inline via PrintStylesheet (manifest +
# inlined-font CSS); comes from the node stage, never from the host.
COPY --from=print-assets --chown=www-data:www-data /var/www/html/public/build ./public/build

# The image is immutable — revalidating timestamps per request is pure overhead.
RUN { \
        echo 'opcache.enable=1'; \
        echo 'opcache.memory_consumption=128'; \
        echo 'opcache.interned_strings_buffer=16'; \
        echo 'opcache.max_accelerated_files=20000'; \
        echo 'opcache.validate_timestamps=0'; \
        echo 'opcache.save_comments=1'; \
    } > /usr/local/etc/php/conf.d/zz-opcache.ini

# Avatar/signature uploads are images — match the dev server's upload headroom.
RUN { \
        echo 'upload_max_filesize=64M'; \
        echo 'post_max_size=64M'; \
        echo 'memory_limit=256M'; \
        echo 'max_execution_time=60'; \
    } > /usr/local/etc/php/conf.d/zz-limits.ini

# Pool sized for this 6 GB host (which also runs the other app stacks): idle
# workers die after 10s, so the cap only bites under real load.
RUN { \
        echo '[www]'; \
        echo 'user = www-data'; \
        echo 'group = www-data'; \
        echo 'listen = 9000'; \
        echo 'pm = dynamic'; \
        echo 'pm.max_children = 10'; \
        echo 'pm.start_servers = 2'; \
        echo 'pm.min_spare_servers = 2'; \
        echo 'pm.max_spare_servers = 5'; \
        echo 'pm.max_requests = 500'; \
        echo 'pm.process_idle_timeout = 10s'; \
        echo 'request_terminate_timeout = 60s'; \
    } > /usr/local/etc/php-fpm.d/www.conf

EXPOSE 9000

# Rebuild the config/route/view/event caches on every boot: bootstrap/cache
# lives in the container's writable layer (only storage/ is a volume), so a
# recreate would otherwise leave each request re-parsing config and routes.
# The image stays immutable — caches are derived state, regenerated at start.
CMD ["sh", "-c", "php artisan optimize --no-interaction && exec php-fpm"]

# ---------------------------------------------------------------------------
# Dev stage — DEFAULT target (docker-compose.yml builds this one): PHP CLI for
# the `php -S` dev server; source is bind-mounted at runtime, nothing baked in.
# Last stage on purpose: builds without an explicit target stay on dev, while
# the production build (target: production) skips this stage entirely.
# ---------------------------------------------------------------------------
FROM php:8.4-cli AS dev

# libjpeg/libwebp/libfreetype must be present *before* gd is built, otherwise
# GD compiles without them and `imagejpeg()` etc. are missing at runtime — which
# silently breaks anything faking an image upload (UploadedFile::fake()->image()).
RUN apt-get update && apt-get install -y \
    git unzip libzip-dev libpng-dev libjpeg-dev libwebp-dev libfreetype6-dev \
    libpq-dev libicu-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install pdo_pgsql zip gd intl pcntl \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

WORKDIR /var/www/html
