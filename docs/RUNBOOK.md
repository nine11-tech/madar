# Runbook

## Local health and diagnostics

- Liveness: `GET /health/live`.
- Readiness: `GET /health/ready`; a non-200 response means MySQL is not ready.
- Logs: `docker compose logs -f app`.
- Migration status: `docker compose exec app php bin/console doctrine:migrations:status`.

Never copy passwords, sessions, or tokens into logs or shell history. The backup and restore scripts read Compose-provided MySQL credentials inside the `database` container and do not print them.

## Local backup

Start only the local database service if needed:

```sh
docker compose up -d database
```

Create a private, non-overwriting SQL dump of the local Compose `madar` database:

```sh
scripts/backup-local.sh
scripts/backup-local.sh /absolute/path/madar-20261201.sql
```

The default output is `backups/madar-<UTC timestamp>.sql`. The script uses `mysqldump --single-transaction --quick` and will refuse to overwrite an existing file. Backups may contain all local application data; protect and delete them according to local policy.

## Disposable restore

Restore requires an explicit, newly named destination. The destination must be lowercase letters/digits/underscores, must not already exist, and may not be `madar`, `madar_test`, or a MySQL system database:

```sh
scripts/restore-disposable.sh madar_restore_20261201 backups/madar-20261201T120000Z.sql
```

The script creates only that new database and imports the dump through the Compose `database` container. It never drops or overwrites an existing database. On an import failure, it removes only the destination database it created during that invocation.

Compare exact table counts after a restore without exposing credentials:

```sh
docker compose exec -T database sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot -NBe "SELECT table_schema, COUNT(*) FROM information_schema.tables WHERE table_schema IN (\"madar\", \"madar_restore_20261201\") GROUP BY table_schema ORDER BY table_schema"'
```

Inspect a disposable database with the application only after explicitly changing the application’s test configuration; do not point the running local application at it accidentally. When finished, clean only the named disposable database after confirming it is disposable:

```sh
docker compose exec -T database sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot -e "DROP DATABASE madar_restore_20261201"'
```

Do not use the cleanup command for `madar`, `madar_test`, or any database not created for this restore.

## External routing dependencies

A failure of OSRM/Nominatim must not block reservation functions; routing should return an explicit unavailable response, and mocked results must never be presented as fresh.
