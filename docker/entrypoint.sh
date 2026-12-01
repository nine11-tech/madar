#!/bin/sh
set -eu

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
fi

exec "$@"
