FROM node:22-bookworm-slim AS frontend
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY assets ./assets
RUN npm run build

FROM php:8.4-fpm-bookworm AS runtime
WORKDIR /app
RUN apt-get update && apt-get install -y --no-install-recommends git unzip libicu-dev libzip-dev \
    && docker-php-ext-install intl pdo_mysql opcache \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock* ./
RUN composer install --no-dev --prefer-dist --no-progress --no-interaction --no-scripts
COPY . .
COPY --from=frontend /app/public/build ./public/build
# Keep an immutable copy available when production mounts the shared public volume.
RUN cp -a public public-dist
COPY docker/entrypoint.sh /usr/local/bin/madar-entrypoint
RUN chmod 0555 /usr/local/bin/madar-entrypoint
RUN composer dump-autoload --classmap-authoritative --no-dev \
    && APP_ENV=prod php bin/console cache:clear --no-warmup \
    && chown -R www-data:www-data var
EXPOSE 9000
ENTRYPOINT ["madar-entrypoint"]
CMD ["php", "-S", "0.0.0.0:8000", "-t", "public"]

# Test image: retains the production build layers but adds PHPUnit and the
# other development tools. It is never used by the runtime or release image.
FROM runtime AS test
RUN composer install --prefer-dist --no-progress --no-interaction
CMD ["php", "vendor/bin/phpunit", "--testdox"]

# Keep the production/runtime image as the default target for Compose and
# release builds; the test profile opts into the test target explicitly.
FROM runtime AS release
