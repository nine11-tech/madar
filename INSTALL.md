# Installation

## Prérequis

Docker et Docker Compose v2. Le poste n’a pas besoin d’installer PHP, Composer, Node ou MySQL.

## Démarrage

```bash
cp .env.example .env.local
docker compose up -d --build
```

L’application sera disponible sur `http://localhost:8080`. Les migrations et fixtures seront exécutées par la procédure documentée dès que le conteneur applicatif est branché.

## Vérifications

```bash
docker compose ps
docker compose logs -f app
```

Les comptes de démonstration seront ajoutés uniquement dans l’environnement `demo`, jamais par défaut en production.

## Limites de l’environnement de développement

Le poste de génération courant ne dispose pas de PHP/Composer et l’accès au socket Docker est refusé ; la validation complète sera exécutée dans CI ou sur une machine Docker autorisée.
