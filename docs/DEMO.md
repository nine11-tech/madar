# Démonstration vérifiable

## Démarrage

Depuis la racine du dépôt, une seule commande démarre l’application, applique les migrations et charge les données de démonstration :

```bash
docker compose up -d --build
```

Ouvrir ensuite [http://localhost:8080](http://localhost:8080). Le port peut être changé avec `MADAR_HTTP_PORT`.

Comptes créés par le seed (`APP_ENV=demo`) :

- conducteur/passager : `demo-driver@madar.local` / `MadarDemo2026!`
- passager : `demo-passenger@madar.local` / `MadarDemo2026!`
- administrateur : `demo-admin@madar.local` / `MadarAdminDemo2026!`

Le compte administrateur est semé uniquement en `APP_ENV=demo`. `/admin` est donc démontrable avec ce compte ; les comptes conducteur/passager restent limités à `ROLE_USER`.

## Parcours et routes réelles

1. Ouvrir `/auth`, se connecter avec un compte seed, puis `/dashboard`.
2. Ouvrir `/driver/publish` avec le compte conducteur. Choisir le véhicule, les villes Agadir → Essaouira → Marrakech → Casablanca et un point de rencontre par arrêt. Le bouton « Localiser » déclenche une recherche Nominatim explicite ; si le fournisseur est indisponible, choisir un point du catalogue. Indiquer l'heure prévue à chaque arrêt, demander la suggestion tarifaire OSRM, puis publier le trajet.
3. Avec le compte passager, ouvrir `/search`, consulter `/trips/{id}`, réserver une portion puis vérifier la réservation dans `/dashboard`.
4. Depuis le dashboard conducteur, ouvrir l’occupation/manifeste et la revue conducteur disponible après trajet terminé. Depuis le dashboard passager, consulter la liste des notifications et marquer un message comme lu.
5. Depuis le dashboard passager, déclencher l’aperçu d’annulation puis confirmer l’annulation ; vérifier le remboursement simulé et la libération des portions.
6. Vérifier l’isolation en tentant d’accéder à la réservation d’un autre utilisateur : l’API doit refuser l’accès.
7. Sur `/trips/{id}`, cliquer « Voir la route réelle ». La carte Leaflet permet zoom et déplacement ; le tracé OSRM et les marqueurs reprennent les points persistés. La route, la distance et l’attribution dépendent du fournisseur configuré ; si OSRM ou les tuiles sont indisponibles, le schéma SVG reste utilisable. Les tests utilisent un client HTTP mocké et ne garantissent pas l’accès à un fournisseur public. La capture de `docs/screenshots/map-simulated-route.png` utilise explicitement une réponse OSRM simulée.
8. Ouvrir `/admin` avec `demo-admin@madar.local`, puis montrer les sept vues bornées, l’annulation d’un trajet avec audit/remboursement simulé/notifications et la modération d’un avis avec confirmation. Avec un compte normal, l’accès doit être refusé.
9. Sur l’assistant conducteur, cliquer explicitement pour suggérer le tarif routier. La règle est de 0,35 DH/km par tronçon OSRM, minimum 10 DH ; simuler le succès puis l’échec fournisseur pour vérifier le fallback.

## Concurrence

Depuis la racine, lancer le profil de vérification isolé (migrations, PHPUnit puis concurrence) :

```bash
docker compose -p madar_verification -f compose.test.yaml up --build --abort-on-container-exit --exit-code-from test
docker compose -p madar_verification -f compose.test.yaml down -v
```

Résultat vérifié : `PASS`, avec 1 worker gagnant, 1 perdant et allocation finale dans la capacité. Le projet et son volume sont distincts de la démonstration ; la seconde commande supprime seulement cette base jetable. Aucun PHP hôte ni port MySQL exposé n’est requis.

## Limites de la démonstration

Les paiements et remboursements sont simulés. Les comptes et secrets ci-dessus sont réservés à `APP_ENV=demo` local. OSRM/Nominatim restent des fournisseurs externes : les tests et le parcours d’échec ne garantissent ni disponibilité ni autorisation d’usage en production. Les résultats Lighthouse mobile/desktop consignés dans `docs/PERFORMANCE.md` sont des mesures de laboratoire locales, pas un score officiel ni une garantie de performance en production. Aucun score officiel du rubric n’est déclaré dans cette documentation.

## Préparation d’entretien

### Démo live en 5 minutes

1. Depuis la racine : `docker compose up -d --build`, puis ouvrir `http://localhost:8080` (ou le port `MADAR_HTTP_PORT`). Expliquer que `compose.yaml` enchaîne MySQL, migrations, seed `APP_ENV=demo`, puis l’application.
2. Se connecter sur `/auth` avec `demo-driver@madar.local` / `MadarDemo2026!`, montrer `/dashboard`, puis `/driver/publish` et le trajet Agadir → Essaouira → Marrakech → Casablanca.
3. Se connecter avec `demo-passenger@madar.local` / `MadarDemo2026!`, ouvrir `/search`, `/trips/{id}`, réserver une portion et revenir au dashboard. Montrer l’aperçu d’annulation, le remboursement simulé et la libération.
4. Montrer « Voir la route réelle », puis préciser que le résultat dépend d’OSRM/Nominatim et qu’un fallback schématique existe. Cliquer explicitement sur la suggestion tarifaire : la règle codée est `max(10 DH, 0,35 DH/km)` par tronçon (`src/Application/Geo/RoutePlanner.php`).
5. Se connecter en admin sur `/admin` avec `demo-admin@madar.local`, montrer une modération ou une annulation auditée, puis conclure avec la commande de concurrence de la section précédente. Ne pas présenter les paiements comme réels ni les fournisseurs publics comme une garantie de production.

### Walkthrough technique en 15 minutes

- **1–3 min — structure.** Présenter le monolithe modulaire : contrôleurs adaptateurs, services d’application, domaine et Doctrine (`docs/ARCHITECTURE.md`). Les principaux cas d’usage sont dans `src/Application/Booking`, `Trip`, `Geo`, `Review` et `Notification`.
- **3–7 min — réservation et concurrence.** Dans `src/Application/Booking/BookingService.php`, `book()` valide les bornes, verrouille la clé d’idempotence puis le trajet et les segments dans une transaction DBAL, vérifie toute la portion et écrit réservation, allocations, paiement simulé, audit et notification atomiquement. Un replay renvoie l’état actuel de la réservation. `cancel()` verrouille trajet puis réservation. La règle métier isolée est testée dans `tests/Unit/Booking/SegmentInventoryTest.php`, et l’intégration MySQL dans `tests/Integration/BookingServiceTest.php`.
- **7–9 min — sécurité.** `config/packages/security.yaml` et `src/Security/DatabaseUserProvider.php` portent l’authentification ; les contrôles par ressource sont dans les services/contrôleurs et `#[IsGranted('ROLE_ADMIN')]` protège `src/Controller/Api/AdminController.php`. CSRF, headers et rate limiting sont traités par `src/EventSubscriber/ApiCsrfSubscriber.php`, `SecurityHeadersSubscriber.php` et `ApiRateLimitSubscriber.php`. Les mutations `/api/*` utilisent le token bucket de `config/packages/rate_limiter.yaml` (120/min) ; son état reste local au conteneur dans le Compose livré, donc un cluster nécessite un stockage partagé.
- **9–11 min — géospatial.** `src/Application/Geo/RoutePlanner.php` reçoit des URL de configuration, interroge Nominatim pour le géocodage et OSRM pour la route, avec cache, timeouts bornés et validation du payload. Les tests `tests/Unit/Geo/RoutePlannerTest.php` utilisent `MockHttpClient` : ils ne prouvent pas la disponibilité d’un fournisseur public.
- **11–13 min — production.** `compose.production.yaml` utilise des images par digest, PHP-FPM derrière Caddy, un MySQL privé/managé et des fournisseurs geo HTTPS approuvés. La commande de migration est `docker compose -f compose.production.yaml run --rm app php bin/console doctrine:migrations:migrate --no-interaction`, puis `docker compose -f compose.production.yaml up -d`. Le Compose local avec `php -S`, secrets de développement et endpoints publics n’est pas exposable sur Internet ; aucun serveur payant n’est provisionné par le dépôt.
- **13–15 min — limites et validation.** Citer `docs/TESTING.md` pour la suite PHPUnit et la base `madar_test`, `scripts/concurrency-final-seat.php` pour la course au dernier siège et `docs/SECURITY.md` pour les limites opérationnelles. Les vues admin d’audit et d’avis sont bornées à 100 lignes (`src/Controller/Api/AdminController.php`) : la pagination admin n’est pas implémentée. Les métriques de performance restent locales et ne sont pas des garanties de production.

### Questions probables et réponses précises

**Pourquoi PHP/Symfony ?** Symfony fournit le routing, la sécurité, CSRF, le cache, le rate limiter et l’injection de dépendances ; les règles métier restent testables hors contrôleur. Le choix est visible dans `config/` et `src/Application/`, pas une promesse de benchmark.

**Pourquoi DBAL/Doctrine et pas un compteur en mémoire ?** La capacité est une donnée MySQL partagée. `BookingService::book()` verrouille les lignes concernées dans une transaction, calcule les réservations confirmées et écrit l’allocation ; `SegmentInventory` exprime l’invariant au niveau domaine. La commande de concurrence fournit le scénario vérifiable, sans annoncer de mesure de débit.

**Que se passe-t-il si deux clients prennent la dernière place ?** Les transactions se sérialisent sur le trajet et les segments ; un seul voit assez de capacité et l’autre reçoit une erreur métier. Les segments sont verrouillés dans un ordre déterministe. La preuve reproductible est la commande `php scripts/concurrency-final-seat.php` exécutée via Docker ci-dessus.

**Comment évitez-vous les doubles réservations lors d’un retry ?** La clé est validée, son empreinte de requête est stockée dans `idempotency_records`, puis la ligne est verrouillée. Même clé avec autre payload : rejet ; même requête après succès : reçu existant. Voir `BookingService.php` et les tests d’intégration.

**Comment empêchez-vous l’accès à la réservation d’un autre utilisateur ?** Le service vérifie le propriétaire avant aperçu/annulation, et les contrôleurs appliquent l’utilisateur authentifié. Le parcours négatif est le point 6 de cette page et les tests HTTP sont dans `tests/Functional/ApiTest.php`.

**Le rate limiter est-il global ?** Non, pas dans le profil livré : `config/packages/rate_limiter.yaml` configure 120 mutations par minute mais l’état est local au conteneur. Plusieurs réplicas exigent un backend partagé ; cette installation n’en fournit pas.

**Que faites-vous si OSRM ou Nominatim tombe ?** `RoutePlanner` applique des timeouts, met en cache les résultats et l’interface conserve un fallback schématique. Les tests mockent HTTP ; un fournisseur externe de production et ses conditions d’utilisation doivent être fournis par l’exploitation.

**Pourquoi un monolithe modulaire plutôt que des microservices ?** La réservation et l’inventaire ont besoin d’une transaction cohérente et le périmètre ne démontre pas le bénéfice de distribuer les frontières. Le découpage `Application`/`Domain`/contrôleurs permet une évolution ultérieure, au prix d’un déploiement et d’une montée en charge principalement unitaires (`docs/ARCHITECTURE.md`).

**Le Compose local est-il prêt pour la production ?** Non. `compose.yaml` est un environnement de démonstration. Le chemin production est `compose.production.yaml` avec digests immuables, secrets externes, PHP-FPM/Caddy et MySQL privé/managé ; DNS, TLS, sauvegardes, supervision, dimensionnement et validation des fournisseurs restent à réaliser dans l’infrastructure cible (`docs/DEPLOYMENT.md`).

**Quel a été le rôle de l’IA ?** Codex a aidé à explorer le cahier des charges, produire des incréments et relire la documentation, sous pilotage humain. Les changements ont été confrontés au code, aux tests et à l’exécution réelle ; `docs/AI-USAGE.md` documente notamment des erreurs corrigées après exécution. L’IA n’est ni un service runtime ni une preuve de qualité automatique.

**Quelles limites faut-il annoncer spontanément ?** Paiements/remboursements simulés ; fournisseurs geo externes et non garantis ; rate limiter local au conteneur ; admin sans pagination (listes bornées à 100) ; mesures Lighthouse locales uniquement ; aucune capacité ou performance de production déduite de cette démo.
