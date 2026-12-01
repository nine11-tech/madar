# Déploiement

## Compose local / démonstration

```bash
cp .env.example .env.local
docker compose up -d --build
docker compose exec app php bin/console doctrine:migrations:migrate --no-interaction
```

Le profil Compose est une démonstration locale : il utilise des identifiants MySQL locaux et active explicitement `MADAR_ALLOW_INSECURE_DEFAULTS=1`. Il ne doit pas être exposé directement à Internet.

## Production

Le fichier `compose.production.yaml` fournit le profil de déploiement de l’application derrière Caddy. Il suppose que MySQL est un service managé ou un service privé déjà disponible via `DATABASE_URL` ; il n’expose ni MySQL ni Redis. Fournir les variables requises depuis un gestionnaire de secrets, puis lancer les migrations une seule fois avant de publier le proxy :

```bash
export MADAR_HOSTNAME=madar.example
export MADAR_IMAGE=ghcr.io/nine11-tech/madar:v0.1.3
export APP_SECRET='un-secret-long-et-aleatoire'
export DATABASE_URL='mysql://user:password@mysql.internal:3306/madar?serverVersion=8.4&charset=utf8mb4'
export DEFAULT_URI='https://madar.example'
docker compose -f compose.production.yaml run --rm app php bin/console doctrine:migrations:migrate --no-interaction
docker compose -f compose.production.yaml up -d
```

Le reverse proxy Caddy termine TLS automatiquement pour un nom DNS public. Le workflow `release.yml` publie l’image `linux/amd64` vérifiée par CI et un SBOM lorsque le tag `v*` est poussé. Les fichiers Docker utilisent des bases compatibles ARM64, mais l’image ARM64 n’a pas été validée par le runner GitHub utilisé ici et n’est donc pas annoncée comme publiée.

Le conteneur refuse les secrets de démonstration lorsque `APP_ENV=prod`. Le reverse proxy doit fournir HTTPS, HSTS et la configuration des proxies de confiance adaptée à l’infrastructure réelle. Aucun serveur payant n’a été provisionné par ce dépôt.

## Mise à jour et retour arrière

1. Construire et scanner l’image immuable du commit.
2. Sauvegarder MySQL.
3. Exécuter `doctrine:migrations:migrate --no-interaction` dans un job contrôlé.
4. Déployer l’image et vérifier `/health/live` puis `/health/ready`.
5. En cas d’échec applicatif, revenir à l’image précédente ; ne jamais annuler une migration destructive sans procédure de restauration testée.
