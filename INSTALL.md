# Installation

## Prérequis

Docker et Docker Compose v2. Le poste n’a pas besoin d’installer PHP, Composer, Node ou MySQL.

## Démarrage

```bash
cp .env.example .env.local
docker compose up -d --build
```

L’application sera disponible sur `http://localhost:8080`. Le conteneur démarre l’application ; les migrations sont explicites afin d’éviter une course entre plusieurs réplicas.

Initialiser le schéma sur une base vide :

```bash
docker compose exec app php bin/console doctrine:migrations:migrate --no-interaction
```

Pour charger les données synthétiques reproductibles, démarrer un environnement explicitement nommé `demo` :

```bash
docker compose run --rm \
  -e APP_ENV=demo \
  -e APP_SECRET=demo-only-secret \
  app php bin/console app:demo:seed --env=demo
```

Les comptes sont `demo-driver@madar.local` et `demo-passenger@madar.local`. Le mot de passe `MadarDemo2026!` est réservé à la démonstration locale et ne doit pas être réutilisé ailleurs.

## Vérifications

```bash
docker compose ps
docker compose logs -f app
```

Tests unitaires et intégration MySQL :

```bash
docker run --rm --network madar_default \
  -e APP_ENV=test -e APP_SECRET=test-secret \
  -e DEFAULT_URI=http://localhost:8080 \
  -e DATABASE_URL='mysql://madar:madar@database:3306/madar?serverVersion=8.4&charset=utf8mb4' \
  -v "$PWD":/app -w /app madar-app php vendor/bin/phpunit --testdox
```

Le seed déterministe est limité à l’environnement `demo`, jamais exécuté automatiquement en production.

## Routage

Les fournisseurs sont configurables via `NOMINATIM_BASE_URL` et `OSRM_BASE_URL`. Les appels sont limités, mis en cache et testés avec des réponses simulées. L’application reste utilisable si le routage est indisponible ; les résultats ne doivent pas être présentés comme une mesure fraîche dans ce cas. Une instance auto-hébergée ou un fournisseur autorisé est recommandé en production.

## Limites connues

Le déploiement HTTPS réel et la revue visuelle des fixtures `demo` restent à valider dans leur environnement cible. Les scans CI GitHub (Composer audit, Gitleaks, Trivy), le build conteneur et le seed local ont été exécutés et documentés dans `docs/STATUS.md`.
