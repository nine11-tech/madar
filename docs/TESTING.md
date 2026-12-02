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

Dernier résultat local vérifié sur MySQL : 28 tests et 141 assertions. CI vert vérifié : `46948415849` sur `c173c6b` (tests, sécurité et smoke HTTP réussis). La concurrence a été exercée avec des connexions MySQL indépendantes pendant la validation de l’inventaire ; le résultat attendu est qu’une seule réservation obtienne le dernier siège. Les tests ne contactent pas Nominatim ou OSRM publics.

Sur un clone propre ne disposant ni de PHP, ni de Composer, ni de `vendor/`, lancer `docker compose -f compose.test.yaml up --build --abort-on-container-exit --exit-code-from test`. Ce profil construit la cible Docker `test`, crée `madar_test`, applique les migrations, valide Doctrine, exécute PHPUnit et la démonstration de concurrence. Il est séparé du volume de démonstration ; supprimer ensuite uniquement ce projet Compose avec `docker compose -f compose.test.yaml down -v`. Résultat vérifié le 1er décembre 2026 : 28 tests, 141 assertions et une seule réservation gagnante sur les deux workers.

La course à la dernière place est reproductible avec deux processus et connexions indépendants. Après la préparation de `madar_test`, lancer la commande Docker de [DEMO.md](DEMO.md#concurrence). Elle refuse la base de démonstration `madar` et vérifie les allocations finales en base. La CI exécute également ce script après PHPUnit.

E2E sur clone frais : le commit poussé `0d0ed8a` a démarré dans `madar_e2e_check` sur le port `18082`. Le scénario a couvert 3 inscriptions, une publication à 4 arrêts, la recherche, deux réservations sur portions non chevauchantes (Essaouira→Marrakech, quantité 2 à 80 DH ; Agadir→Essaouira, quantité 2 à 60 DH), l’auto-réservation refusée (422), l’annulation par un autre utilisateur refusée (403), l’avis trop précoce refusé (422), le manifeste, l’annulation passager/rejeu idempotent, puis l’annulation admin de trajet avec 2 réservations annulées, 2 remboursements simulés et une notification `trip.cancelled`. Après passage des horaires dans le passé, la clôture conducteur, les avis passager→conducteur et conducteur→passager, le doublon d’avis (422), la modération d’un avis et l’audit ont été vérifiés. Projet et volume jetables supprimés ensuite.

Vérifications complémentaires réalisées localement : lint Twig, `doctrine:schema:validate`, statut des migrations (6), audit Lighthouse mobile dans Chromium 159 sur Moto G Power 2022 (100 dans les quatre catégories, LCP 1,4 s, CLS 0,002, TBT 0 ms), parcours mobile admin/notifications/tarif routier avec succès et échec mockés, 49 écrans aux largeurs 320–1920 px sans débordement ni erreur de page et scan axe WCAG sans violation sur 7 pages clés après correction de contraste admin, smoke HTTPS jetable avec FPM/Caddy, sauvegarde/restauration et démarrage de la démonstration en une commande. La correction de contraste fait partie du commit `69e053f`. Les CWV de production externe, les données de terrain et l’accès réel aux fournisseurs géospatiaux ne sont pas testés.

La carte Leaflet et le bundle associé ont été construits localement ; la réponse OSRM déterministe a été vérifiée sur quatre villes et renvoie la géométrie et trois tronçons. Le flux Nominatim reste déclenché par le bouton « Localiser », mis en cache, limité par le limiteur global local et borné aux coordonnées marocaines. Aucun trafic automatisé de test n’est envoyé à Nominatim.
