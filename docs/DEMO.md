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

Le seed ne crée pas de compte administrateur et ces deux comptes ont uniquement `ROLE_USER`. `/admin` et `/api/admin/*` doivent donc être montrés comme refusés avec ces identifiants. Pour une démonstration administrateur, utiliser un compte de l’environnement de démonstration auquel `ROLE_ADMIN` a été attribué séparément ; aucun identifiant admin n’est fourni par le dépôt.

## Parcours et routes réelles

1. Ouvrir `/auth`, se connecter avec un compte seed, puis `/dashboard`.
2. Ouvrir `/driver/publish` avec le compte conducteur et publier un trajet multi-étapes (Agadir → Essaouira → Marrakech → Casablanca), avec points de rencontre et prix par portion.
3. Avec le compte passager, ouvrir `/search`, consulter `/trips/{id}`, réserver une portion puis vérifier la réservation dans `/dashboard`.
4. Depuis le dashboard conducteur, ouvrir l’occupation/manifeste et la revue conducteur disponible après trajet terminé. Depuis le dashboard passager, consulter l’avis et les notifications visibles.
5. Depuis le dashboard passager, déclencher l’aperçu d’annulation puis confirmer l’annulation ; vérifier le remboursement simulé et la libération des portions.
6. Vérifier l’isolation en tentant d’accéder à la réservation d’un autre utilisateur : l’API doit refuser l’accès.
7. Sur `/trips/{id}`, cliquer « Voir la route réelle ». La route, la distance et l’attribution dépendent du fournisseur configuré ; si OSRM/Nominatim est indisponible, le fallback schématique reste utilisable. Les tests utilisent un client HTTP mocké et ne garantissent pas l’accès à un fournisseur public.
8. Ouvrir `/admin` avec un compte normal pour montrer le refus. Avec un compte `ROLE_ADMIN` disponible dans l’environnement, montrer les sept vues bornées, l’audit et la modération d’un avis avec confirmation.

## Concurrence

Après avoir démarré Compose et préparé/migré `madar_test` comme indiqué dans `docs/TESTING.md`, lancer depuis la racine :

```bash
docker run --rm --network madar_default \
  -e APP_ENV=test -e APP_DEBUG=0 -e APP_SECRET=test-secret \
  -e 'DATABASE_URL=mysql://madar:madar@database:3306/madar_test?serverVersion=8.4&charset=utf8mb4' \
  -v "$PWD":/app -w /app madar-app \
  php scripts/concurrency-final-seat.php
```

Résultat vérifié : `PASS`, avec 1 worker gagnant, 1 perdant et allocation finale dans la capacité. La commande s’exécute dans Docker, utilise le réseau Compose et ne suppose ni PHP hôte ni port MySQL exposé.

## Limites de la démonstration

Les paiements sont simulés. Les comptes et secrets ci-dessus sont réservés à `APP_ENV=demo` local. Les résultats Lighthouse mobile/desktop consignés dans `docs/PERFORMANCE.md` sont des mesures de laboratoire locales, pas un score officiel ni une garantie de performance en production. Aucun score officiel du rubric n’est déclaré dans cette documentation.
