# Déploiement

## Compose local / démonstration

```bash
cp .env.example .env.local
docker compose up -d --build
docker compose exec app php bin/console doctrine:migrations:migrate --no-interaction
```

Le profil Compose est une démonstration locale : il utilise des identifiants MySQL locaux et active explicitement `MADAR_ALLOW_INSECURE_DEFAULTS=1`. Il ne doit pas être exposé directement à Internet.

## Production

Construire l’image depuis un commit testé, fournir `APP_SECRET` et `DATABASE_URL` via le gestionnaire de secrets, désactiver l’exception `MADAR_ALLOW_INSECURE_DEFAULTS`, puis exécuter les migrations une seule fois avant de mettre les réplicas applicatifs derrière un reverse proxy TLS. MySQL et Redis éventuel ne sont pas exposés publiquement.

Le conteneur refuse les secrets de démonstration lorsque `APP_ENV=prod`. Le reverse proxy doit fournir HTTPS, HSTS et la configuration des proxies de confiance adaptée à l’infrastructure réelle. Aucun serveur payant n’a été provisionné par ce dépôt.

## Mise à jour et retour arrière

1. Construire et scanner l’image immuable du commit.
2. Sauvegarder MySQL.
3. Exécuter `doctrine:migrations:migrate --no-interaction` dans un job contrôlé.
4. Déployer l’image et vérifier `/health/live` puis `/health/ready`.
5. En cas d’échec applicatif, revenir à l’image précédente ; ne jamais annuler une migration destructive sans procédure de restauration testée.
