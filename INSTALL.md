# Installation

## Prérequis

Docker et Docker Compose v2. Le poste n’a pas besoin d’installer PHP, Composer, Node ou MySQL.

## Démarrage

```bash
docker compose up -d --build
```

Une seule commande construit l’image puis démarre MySQL, attend qu’il soit sain, applique les migrations et charge les données de démonstration de façon déterministe avant de démarrer l’application. Les services de migration et de seed sont ponctuels et idempotents ; les relancer ne supprime pas le volume `madar_db`.

Le fichier `.env.example` contient uniquement des valeurs de démonstration sûres. Le profil Compose local utilise ses propres valeurs par défaut ; les secrets réels doivent être fournis par l’environnement de déploiement et ne doivent jamais être ajoutés à Git.

L’application sera disponible sur `http://localhost:8080`, liée à `127.0.0.1` par défaut. MySQL reste accessible uniquement sur le réseau Compose, sans port publié sur l’hôte.

En cas de besoin, les opérations ponctuelles peuvent aussi être lancées manuellement (elles sont déjà exécutées par la commande de démarrage) :

```bash
docker compose run --rm migration
docker compose run --rm demo-seed
```

Comptes de démonstration :

- utilisateur conducteur : `demo-driver@madar.local` / `MadarDemo2026!`
- utilisateur passager : `demo-passenger@madar.local` / `MadarDemo2026!`
- administrateur de démonstration : `demo-admin@madar.local` / `MadarAdminDemo2026!`

Le compte administrateur permet de vérifier `http://localhost:8080/admin`. Ces mots de passe sont réservés à la démonstration locale et ne doivent pas être réutilisés ailleurs.

## Vérifications

```bash
docker compose ps
docker compose logs -f app
```

Tests unitaires et intégration MySQL : suivre [docs/TESTING.md](docs/TESTING.md), qui crée une base `madar_test` séparée. Ne lancez pas la suite contre la base `madar` de démonstration.

Le seed déterministe, y compris le compte administrateur, est limité à l’environnement `demo` et n’est pas ajouté à `compose.production.yaml`. Il refuse explicitement toute exécution hors de `APP_ENV=demo`.

## Routage

Les fournisseurs sont configurables via `NOMINATIM_BASE_URL` et `OSRM_BASE_URL`. Les appels sont limités, mis en cache et testés avec des réponses simulées. L’application reste utilisable si le routage est indisponible ; les résultats ne doivent pas être présentés comme une mesure fraîche dans ce cas. Une instance auto-hébergée ou un fournisseur autorisé est recommandé en production.

## Limites connues

Le déploiement HTTPS réel reste à valider dans son environnement cible. Les scans CI GitHub (Composer audit, npm audit, Gitleaks, Trivy), le build conteneur et le seed local sont suivis dans `docs/STATUS.md`.
