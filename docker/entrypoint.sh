#!/bin/sh
set -eu

if [ "${MADAR_PUBLIC_VOLUME:-0}" = "1" ]; then
    if [ ! -d /app/public-dist ]; then
        echo "/app/public-dist is missing; cannot populate the production public volume" >&2
        exit 1
    fi
    mkdir -p /app/public
    find /app/public -mindepth 1 -maxdepth 1 -exec rm -rf -- {} +
    cp -a /app/public-dist/. /app/public/
fi

if [ "${APP_ENV:-prod}" = "prod" ] && [ "${MADAR_ALLOW_INSECURE_DEFAULTS:-0}" != "1" ]; then
    case "${APP_SECRET:-}" in
        ''|local-only-change-me|change-me-in-each-environment|change-me-in-production)
            echo "APP_SECRET must be explicitly configured for production" >&2
            exit 1
            ;;
    esac
    case "${DATABASE_URL:-}" in
        *'madar:madar@database:'*|*'local-root-only'*)
            echo "DATABASE_URL must be explicitly configured for production" >&2
            exit 1
            ;;
    esac
    if [ -n "${NOMINATIM_BASE_URL:-}" ]; then
        case "$NOMINATIM_BASE_URL" in
            https://nominatim.openstreetmap.org|https://nominatim.openstreetmap.org/)
                echo "NOMINATIM_BASE_URL must not use the public demo endpoint in production" >&2
                exit 1
                ;;
        esac
    fi
    if [ -n "${OSRM_BASE_URL:-}" ]; then
        case "$OSRM_BASE_URL" in
            https://router.project-osrm.org|https://router.project-osrm.org/)
                echo "OSRM_BASE_URL must not use the public demo endpoint in production" >&2
                exit 1
                ;;
        esac
    fi
fi

exec "$@"
