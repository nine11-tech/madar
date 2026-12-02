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
# Symfony's runtime expects the dotenv path to exist during image compilation.
# Keep it empty: all actual configuration is injected by Compose/runtime env.
RUN touch .env
# Keep an immutable copy available when production mounts the shared public volume.
RUN cp -a public public-dist
COPY docker/entrypoint.sh /usr/local/bin/madar-entrypoint
RUN chmod 0555 /usr/local/bin/madar-entrypoint
RUN composer dump-autoload --classmap-authoritative --no-dev \
    && APP_ENV=prod APP_SECRET=build-only-secret DATABASE_URL=mysql://build:build@localhost:3306/build DEFAULT_URI=http://127.0.0.1 NOMINATIM_BASE_URL=https://nominatim.invalid OSRM_BASE_URL=https://osrm.invalid php bin/console cache:clear --no-warmup \
    && chown -R www-data:www-data var
EXPOSE 9000
ENTRYPOINT ["madar-entrypoint"]
CMD ["php", "-S", "0.0.0.0:8000", "-t", "public"]

# Test image: retains the production build layers but adds PHPUnit and the
# other development tools. It is never used by the runtime or release image.
FROM runtime AS test
RUN APP_ENV=test APP_SECRET=test-build-secret DATABASE_URL=mysql://test:test@localhost:3306/test DEFAULT_URI=http://127.0.0.1 NOMINATIM_BASE_URL=https://nominatim.invalid OSRM_BASE_URL=https://osrm.invalid composer install --prefer-dist --no-progress --no-interaction
CMD ["php", "vendor/bin/phpunit", "--testdox"]

# Keep the production/runtime image as the default target for Compose and
# release builds; the test profile opts into the test target explicitly.
FROM runtime AS release
