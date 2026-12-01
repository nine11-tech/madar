# MADAR — état vérifié

Dernière mise à jour : 2026-12-01.

## Vérifié

- Sources officielles EMC lues : `README.md`, `md/00-demarche.md` et les quatre sujets.
- Sujet 3 sélectionné exclusivement.
- Date limite identifiée : 2 décembre 2026 à 22h00, heure du Maroc.
- Dépôt applicatif isolé initialisé sous `madar/`.
- Cible technique définie : Symfony 7.4, PHP 8.2+, MySQL 8.4, Doctrine.

## Vérification d’environnement (2026-12-01)

- Docker 29.4.3 et Compose v5.1.3 disponibles.
- GitHub CLI authentifié comme `nine11-tech`.
- Image PHP 8.4 construite avec installation Composer verrouillée.
- Compose MySQL 8.4 démarré et `/health/live` vérifié en HTTP 200.
- PHPUnit 11 exécuté dans PHP 8.4 : 4 tests, 7 assertions, succès.

## P0 suivant

1. Implémenter le modèle persistant et les migrations MySQL.
2. Implémenter le moteur de réservation transactionnel et ses tests MySQL.
3. Livrer les parcours UI et l’environnement Compose.
