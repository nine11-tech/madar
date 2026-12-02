# Déploiement

## Compose local / démonstration

```bash
docker compose up -d --build
```

Le profil Compose est une démonstration locale : il utilise des identifiants MySQL locaux et active explicitement `MADAR_ALLOW_INSECURE_DEFAULTS=1`. Il ne doit pas être exposé directement à Internet.

## Production

Le fichier `compose.production.yaml` fournit le profil de déploiement de l’application derrière Caddy avec PHP-FPM en premier plan sur le port interne `9000`. Il suppose que MySQL est un service managé ou un service privé déjà disponible via `DATABASE_URL` ; il n’expose ni MySQL ni Redis. Toutes les variables ci-dessous sont obligatoires en production : il n’y a aucun fallback vers `latest`, vers un tag mutable, ou vers les endpoints publics de démonstration.

`MADAR_IMAGE_REPOSITORY` + `MADAR_IMAGE_DIGEST` et `MADAR_PROXY_IMAGE_REPOSITORY` + `MADAR_PROXY_IMAGE_DIGEST` forment les références OCI immuables. Le Compose exige le schéma `repository@sha256:digest` ; le digest doit contenir les 64 caractères hexadécimaux de l’image construite et approuvée par votre pipeline. `NOMINATIM_BASE_URL` et `OSRM_BASE_URL` doivent pointer vers des fournisseurs HTTPS explicitement approuvés par l’exploitation, par exemple des instances auto-hébergées ou un contrat fournisseur. `https://nominatim.openstreetmap.org` et `https://router.project-osrm.org` sont des endpoints publics de démonstration et sont refusés en production.

Fournir les variables requises depuis un gestionnaire de secrets, puis lancer les migrations une seule fois avant de publier le proxy :

```bash
export MADAR_HOSTNAME=madar.example
export MADAR_IMAGE_REPOSITORY=ghcr.io/nine11-tech/madar
export MADAR_IMAGE_DIGEST=0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef
export MADAR_PROXY_IMAGE_REPOSITORY=caddy
export MADAR_PROXY_IMAGE_DIGEST=0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef
export APP_SECRET='un-secret-long-et-aleatoire'
export DATABASE_URL='mysql://user:password@mysql.internal:3306/madar?serverVersion=8.4&charset=utf8mb4'
export DEFAULT_URI='https://madar.example'
export NOMINATIM_BASE_URL='https://nominatim.internal.example'
export OSRM_BASE_URL='https://osrm.internal.example'
docker compose -f compose.production.yaml run --rm app php bin/console doctrine:migrations:migrate --no-interaction
docker compose -f compose.production.yaml up -d
```

Au démarrage production, l’entrypoint copie le contenu de l’image depuis `/app/public-dist` vers le volume nommé `madar_public`. L’application monte ce volume en lecture-écriture et Caddy le monte en lecture seule à `/app/public`, ce qui permet à Caddy de servir les assets statiques et de transmettre les scripts PHP à `app:9000` via `php_fastcgi`. Le healthcheck de l’application vérifie l’écoute TCP de PHP-FPM ; celui de Caddy vérifie `/health/live` via HTTPS.

Le reverse proxy Caddy termine TLS automatiquement pour un nom DNS public. Le workflow `release.yml` publie une image `linux/amd64` et un SBOM lorsque le tag `v*` est poussé. **Le tag doit être créé seulement après vérification manuelle de la CI du même commit** : le workflow de publication ne dépend pas techniquement de cette CI. Les fichiers Docker utilisent des bases compatibles ARM64, mais l’image ARM64 n’a pas été validée par le runner GitHub utilisé ici et n’est donc pas annoncée comme publiée.

La configuration Compose de production refuse les variables manquantes pour les images et les fournisseurs de routage ; les références d’image doivent suivre le contrat digest documenté ci-dessus, et les fournisseurs doivent être des URL HTTPS approuvées. Lorsque `APP_ENV=prod` et que les variables de routage sont présentes, l’entrypoint refuse explicitement `https://nominatim.openstreetmap.org` (avec ou sans slash final) et `https://router.project-osrm.org` (avec ou sans slash final). Les variables de routage absentes restent tolérées par l’entrypoint afin de préserver les smoke tests d’image CI qui n’exécutent pas l’application ; Compose production, lui, les exige. L’entrypoint refuse aussi les secrets de démonstration lorsque `APP_ENV=prod`. Le reverse proxy doit fournir HTTPS, HSTS et la configuration des proxies de confiance adaptée à l’infrastructure réelle. Aucun serveur payant n’a été provisionné par ce dépôt.

### Différence avec le profil local

`compose.yaml` et `.env.example` restent un profil local/démonstration : ils utilisent MySQL local, des secrets de développement et les endpoints publics configurés pour faciliter une démonstration sans infrastructure supplémentaire. Ce profil ne doit pas être exposé à Internet et n’est pas une configuration de production. Le profil production exige au contraire une image par digest, des secrets externes, un MySQL privé/managé et des fournisseurs Nominatim/OSRM approuvés ; il ne remplace pas ces dépendances par un service public de démonstration.

Le profil local conserve le comportement existant `docker compose up -d --build` et lance `php -S` pour la démonstration. Ce serveur intégré n’est pas une solution PHP de production autonome. Le profil production n’utilise pas cette commande : il lance PHP-FPM avec `php-fpm -F` et Caddy devant lui. La configuration PHP-FPM/Caddy est un chemin de production vérifiable, mais ses performances, TLS, DNS, sauvegardes, supervision et dimensionnement doivent encore être validés dans l’environnement cible.

## Mise à jour et retour arrière

1. Construire et scanner l’image immuable du commit.
2. Sauvegarder MySQL.
3. Exécuter `doctrine:migrations:migrate --no-interaction` dans un job contrôlé.
4. Déployer l’image et vérifier `/health/live` puis `/health/ready`.
5. En cas d’échec applicatif, revenir à l’image précédente ; ne jamais annuler une migration destructive sans procédure de restauration testée.
