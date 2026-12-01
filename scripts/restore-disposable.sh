#!/usr/bin/env bash
set -euo pipefail

usage() {
    printf 'Usage: %s DESTINATION_DATABASE BACKUP_FILE\n' "$0" >&2
}

if [[ $# -ne 2 ]]; then
    usage
    exit 2
fi

destination="$1"
backup_path="$2"
if [[ ! "$destination" =~ ^[a-z][a-z0-9_]{0,63}$ ]]; then
    printf 'Invalid database name: use lowercase letters, digits, and underscores only.\n' >&2
    exit 2
fi
case "$destination" in
    madar|madar_test|information_schema|mysql|performance_schema|sys)
        printf 'Refusing protected database name: %s\n' "$destination" >&2
        exit 2
        ;;
esac
if [[ ! -f "$backup_path" || ! -r "$backup_path" ]]; then
    printf 'Backup file is not readable: %s\n' "$backup_path" >&2
    exit 2
fi

existing_databases="$(docker compose exec -T database sh -c '
    MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot -NBe "SHOW DATABASES"
')"
if grep -Fqx -- "$destination" <<<"$existing_databases"; then
    printf 'Refusing to use an existing database: %s\n' "$destination" >&2
    exit 1
fi

created=0
cleanup_on_failure() {
    if [[ "$created" == 1 ]]; then
        docker compose exec -T -e DESTINATION_DATABASE="$destination" database sh -c '
            MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -uroot -e "DROP DATABASE \`$DESTINATION_DATABASE\`"
        ' >/dev/null
    fi
}
trap cleanup_on_failure ERR

docker compose exec -T -e DESTINATION_DATABASE="$destination" database sh -c '
    MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -uroot -e "CREATE DATABASE \`$DESTINATION_DATABASE\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
' >/dev/null
created=1
docker compose exec -T -e DESTINATION_DATABASE="$destination" database sh -c '
    MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysql -uroot "$DESTINATION_DATABASE"
' <"$backup_path"
trap - ERR
printf 'Restored %s into new disposable database %s\n' "$backup_path" "$destination"
