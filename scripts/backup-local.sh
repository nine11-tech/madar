#!/usr/bin/env bash
set -euo pipefail

output_path="${1:-backups/madar-$(date -u +%Y%m%dT%H%M%SZ).sql}"
if [[ -e "$output_path" ]]; then
    printf 'Refusing to overwrite existing file: %s\n' "$output_path" >&2
    exit 1
fi

mkdir -p "$(dirname -- "$output_path")"
temporary_path="${output_path}.tmp.$$"
trap 'rm -f -- "$temporary_path"' EXIT
umask 077

docker compose exec -T database sh -c '
    set -eu
    test "${MYSQL_DATABASE:-}" = madar
    test -n "${MYSQL_USER:-}" -a -n "${MYSQL_PASSWORD:-}"
    MYSQL_PWD="$MYSQL_PASSWORD" exec mysqldump --single-transaction --quick --no-tablespaces --routines --events --triggers --hex-blob \
        -u"$MYSQL_USER" "$MYSQL_DATABASE"
' >"$temporary_path"

mv -- "$temporary_path" "$output_path"
trap - EXIT
printf 'Backup written to %s\n' "$output_path"
