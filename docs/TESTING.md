# Stratégie de test

La suite combine unités du domaine (`SegmentInventory`, `Price`), intégration MySQL (`BookingService`, idempotence, annulation, avis), tests HTTP Symfony (authentification, autorisation, publication, dashboard, health) et contrats géospatiaux avec `MockHttpClient`.

La suite modifie ses données. Créez une base locale dédiée une seule fois, sans toucher à la base `madar` utilisée par la démonstration :

```bash
docker compose exec -T database mysql -uroot -plocal-root-only -e "CREATE DATABASE IF NOT EXISTS madar_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL PRIVILEGES ON madar_test.* TO 'madar'@'%'; FLUSH PRIVILEGES;"
```

Commande reproductible dans l’environnement Compose :

```bash
docker run --rm --network madar_default \
  -e APP_ENV=test -e APP_DEBUG=0 -e APP_SECRET=test-secret -e DEFAULT_URI=http://127.0.0.1:8080 \
  -e DATABASE_URL='mysql://madar:madar@database:3306/madar_test?serverVersion=8.4&charset=utf8mb4' \
  -v "$PWD":/app -w /app madar-app sh -lc \
  'php bin/console doctrine:migrations:migrate --no-interaction --env=test && php bin/console cache:clear --env=test --no-warmup && php vendor/bin/phpunit --testdox'
```

Dernier résultat vérifié : 25 tests et 132 assertions. La concurrence a été exercée avec des connexions MySQL indépendantes pendant la validation de l’inventaire ; le résultat attendu est qu’une seule réservation obtienne le dernier siège. Les tests ne contactent pas Nominatim ou OSRM publics.

La course à la dernière place est reproductible avec deux processus et connexions indépendants. Après la préparation de `madar_test`, lancer la commande Docker de [DEMO.md](DEMO.md#concurrence). Elle refuse la base de démonstration `madar` et vérifie les allocations finales en base. La CI exécute également ce script après PHPUnit.

Vérifications complémentaires réalisées localement : lint Twig, audit Lighthouse mobile dans Chromium 159 sur Moto G Power 2022 (100 dans les quatre catégories, LCP 1,4 s, CLS 0,002, TBT 0 ms), smoke HTTPS jetable avec FPM/Caddy, sauvegarde/restauration et démarrage de la démonstration en une commande. Les CWV de production externe et les données de terrain ne sont pas testés.
