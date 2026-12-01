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
- Migration MySQL exécutée sur Compose : 9 tables métier créées.
- Test d’intégration MySQL : 7 tests, 13 assertions, succès.
- Test manuel de concurrence : deux réservations concurrentes de la dernière place, une seule acceptée.
- Annulation passager vérifiée : libération de la portion, remboursement simulé, répétition sans double effet et refus d’un autre passager.
- HTTP API vérifiée : inscription, connexion JSON/session, recherche publique et refus d’une réservation non authentifiée.
- Publication conducteur vérifiée : véhicule détenu, trajet multi-étapes, capacité propagée aux segments et prix par portion.
- Annulation conducteur vérifiée : toutes les réservations confirmées sont annulées et remboursées atomiquement.
- Cycle terminé et avis vérifiés : clôture conducteur, participation réelle, auto-évaluation interdite et unicité de la relation.
- Surface web vérifiée : landing page française responsive, formulaire de recherche et résultats liés au moteur réel.

## P0 suivant

1. Ajouter les notifications et les parcours dashboard.
2. Ajouter la géolocalisation/routage avec dégradation contrôlée.
3. Ajouter l’outillage CI/CD, les headers et le packaging de déploiement.
