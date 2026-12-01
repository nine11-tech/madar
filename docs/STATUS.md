# MADAR — état vérifié

Dernière mise à jour : 2026-12-01.

## Vérifié

- Sources officielles EMC lues : `README.md`, `md/00-demarche.md` et les quatre sujets.
- Sujet 3 sélectionné exclusivement.
- Date limite identifiée : 2 décembre 2026 à 22h00, heure du Maroc.
- Dépôt applicatif isolé initialisé sous `madar/`.
- Cible technique définie : Symfony 7.4, PHP 8.2+, MySQL 8.4, Doctrine.

## Vérification d’environnement (2026-12-01)

- Refonte visuelle : grille de recherche, formulaires, navigation, tableau de bord et écrans mobiles revus dans Chromium aux largeurs 320, 390, 768 et 1440 px ; aucun débordement horizontal ni erreur console observés sur les écrans publics. La politique CSP autorise les scripts de page par empreinte SHA-256 calculée sur la réponse.

- Docker 29.4.3 et Compose v5.1.3 disponibles.
- GitHub CLI authentifié comme `nine11-tech`.
- Image PHP 8.4 construite avec installation Composer verrouillée.
- Compose MySQL 8.4 démarré et `/health/live` vérifié en HTTP 200.
- PHPUnit 11 exécuté dans PHP 8.4 : 23 tests, 95 assertions, succès.
- Migration MySQL exécutée sur Compose : 12 tables métier créées.
- Test d’intégration MySQL : 7 tests, 13 assertions, succès.
- Test manuel de concurrence : deux réservations concurrentes de la dernière place, une seule acceptée.
- Annulation passager vérifiée : libération de la portion, remboursement simulé, répétition sans double effet et refus d’un autre passager.
- HTTP API vérifiée : inscription, connexion JSON/session, recherche publique et refus d’une réservation non authentifiée.
- Publication conducteur vérifiée : véhicule détenu, trajet multi-étapes, capacité propagée aux segments et prix par portion.
- Annulation conducteur vérifiée : toutes les réservations confirmées sont annulées et remboursées atomiquement.
- Cycle terminé et avis vérifiés : clôture conducteur, participation réelle, auto-évaluation interdite et unicité de la relation.
- Surface web vérifiée : landing page française responsive, formulaire de recherche et résultats liés au moteur réel.
- Routage vérifié par tests déterministes : client OSRM configuré, géométrie, cache, timeouts et réponse indisponible ; endpoint de prévisualisation avec attribution OSM.
- Géocodage explicite Nominatim exposé par `/api/geo/geocode`, sans autocomplétion client et avec attribution/fallback contrôlé.
- Health readiness MySQL et headers CSP, anti-frame, `nosniff`, referrer et permissions vérifiés par test fonctionnel.
- Seed `app:demo:seed` vérifié deux fois avec succès et sans doublons ; il est refusé hors de `APP_ENV=demo`.
- Garde de démarrage conteneur vérifiée : les secrets par défaut sont refusés en production, tandis que le profil Compose local reste lançable explicitement.
- Espace personnel `/dashboard`, profil `/api/me` et vue opérationnelle `/api/admin/overview` ajoutés ; autorisation administrateur vérifiée par test négatif puis rôle serveur.
- CI de sécurité vérifiée sur le dernier run : Composer audit, Gitleaks et Trivy filesystem passent ; le build et le smoke test conteneur passent également.
- Release `v0.1.5` vérifiée : run GitHub Actions `46679680733` publié avec succès sur GHCR en `linux/amd64` et généré le SBOM ; ARM64 reste non validé.
- API booking list, prévisualisation d’annulation, détail public d’un trajet, manifeste conducteur par arrêt et audit opérationnel administrateur ajoutés et couverts par les tests fonctionnels.
- Meeting points, centre de notifications affiché dans l’espace personnel, token CSRF de session et rate limiting des mutations ajoutés ; le token manquant est vérifié par test fonctionnel.
- Analytics conducteur ajoutées : réservations, places vendues, revenu simulé et occupation par segment via `/api/driver/analytics`.
- Surfaces navigateur ajoutées : authentification `/auth`, réservation depuis le détail d’un trajet, assistant de publication `/driver/publish` et modération des avis dans `/admin`.

## P0 suivant

1. Ajouter une gestion visuelle des meeting points et enrichir les préférences de profil.
2. Finaliser les vérifications navigateur, performance et déploiement HTTPS réel.
