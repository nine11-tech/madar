# MADAR — état vérifié

Dernière mise à jour : 2026-12-01.

## Vérifié

- Sources officielles EMC lues : `README.md`, `md/00-demarche.md` et les quatre sujets.
- Sujet 3 sélectionné exclusivement.
- Date limite identifiée : 2 décembre 2026 à 22h00, heure du Maroc.
- Dépôt applicatif isolé initialisé sous `madar/`.
- Cible technique définie : Symfony 7.4, PHP 8.2+, MySQL 8.4, Doctrine.

## Bloquants d’environnement actuels

- PHP et Composer absents du poste.
- Permission refusée sur `/var/run/docker.sock`.
- Authentification GitHub `nine11-tech` expirée ; aucun push ne sera prétendu effectué.

## P0 suivant

1. Installer le squelette Symfony via CI/Docker autorisé.
2. Implémenter le modèle et les migrations.
3. Implémenter le moteur de réservation transactionnel et ses tests MySQL.
4. Livrer les parcours UI et l’environnement Compose.
