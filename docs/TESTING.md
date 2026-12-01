# Stratégie de test

La suite combine unités du domaine (`SegmentInventory`, `Price`), intégration MySQL (`BookingService`, idempotence, annulation, avis), tests HTTP Symfony (authentification, autorisation, publication, dashboard, health) et contrats géospatiaux avec `MockHttpClient`.

Commande reproductible dans l’environnement Compose :

```bash
docker run --rm --network madar_default \
  -e APP_ENV=test -e APP_DEBUG=0 -e APP_SECRET=test-secret \
  -e DATABASE_URL='mysql://madar:madar@database:3306/madar?serverVersion=8.4&charset=utf8mb4' \
  -v "$PWD":/app -w /app madar-app sh -lc \
  'php bin/console cache:clear --env=test --no-warmup && php vendor/bin/phpunit --testdox'
```

Dernier résultat vérifié : 23 tests et 69 assertions. La concurrence a été exercée avec des connexions MySQL indépendantes pendant la validation de l’inventaire ; le résultat attendu est qu’une seule réservation obtienne le dernier siège. Les tests ne contactent pas Nominatim ou OSRM publics.
