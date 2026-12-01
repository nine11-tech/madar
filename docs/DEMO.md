# Démonstration vérifiable

Préparer l’environnement :

```bash
docker compose up -d --build
docker compose exec app php bin/console doctrine:migrations:migrate --no-interaction
docker compose run --rm -e APP_ENV=demo -e APP_SECRET=demo-only-secret app php bin/console app:demo:seed --env=demo
```

1. Publier Agadir → Essaouira → Marrakech → Casablanca.
2. Réserver Agadir → Marrakech puis Essaouira → Casablanca.
3. Visualiser les segments consommés et réutilisés.
4. Lancer le scénario concurrent du dernier siège.
5. Depuis `/dashboard`, ouvrir l’aperçu d’annulation passager et confirmer le remboursement simulé ; vérifier la libération exacte.
6. Tenter un accès à une réservation tierce et montrer le refus.
7. Dans le détail du trajet, cliquer « Voir la route réelle » pour charger distance, tracé et attribution OSM depuis le fournisseur configuré. L’aperçu schématique reste utilisable si le fournisseur ne répond pas.
8. Ouvrir `/dashboard` comme conducteur pour montrer l’occupation par portion et les montées/descentes ; vérifier que `/admin` refuse un compte normal. Avec un compte doté du rôle `ROLE_ADMIN`, montrer les vues bornées et la modération avec confirmation.

Le seed crée `demo-driver@madar.local` et `demo-passenger@madar.local` avec le mot de passe local `MadarDemo2026!`. Les appels au fournisseur de routage public ne sont pas utilisés par les tests automatisés ; ils doivent être remplacés par un endpoint autorisé ou auto-hébergé pour une démonstration commerciale.
