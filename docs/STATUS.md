# MADAR — état vérifié

Dernière mise à jour : 2026-12-01.

## Vérifié

- Sources officielles EMC lues : `README.md`, `md/00-demarche.md` et les quatre sujets.
- Sujet 3 sélectionné exclusivement.
- Date limite identifiée : 2 décembre 2026 à 22h00, heure du Maroc.
- Dépôt applicatif isolé initialisé sous `madar/`.
- Cible technique définie : Symfony 7.4, PHP 8.2+, MySQL 8.4, Doctrine.

## Vérification d’environnement (2026-12-01)

- Refonte visuelle : scène Three.js plein écran avec caméra liée au défilement entre Agadir, Essaouira, Marrakech et Casablanca ; fond continu, illustration SVG de secours si WebGL manque et préférence `prefers-reduced-motion` respectée. Connexion et inscription réunies dans un seul panneau à bascule. Recherche, détail et réservation, publication conducteur, dashboard et administration revus dans Chromium aux largeurs 320, 375, 390, 768, 1024, 1440 et 1920 px ; aucun débordement horizontal ni erreur console de page observés sur les écrans publics. La politique CSP autorise les scripts de page externes et les scripts inline existants par empreinte SHA-256 calculée sur la réponse.
- Parcours navigateur mobile vérifié : connexion conducteur, publication d’un trajet, sélection d’une portion par un passager, aperçu à 35 DH et confirmation de réservation. L’interface de publication utilise le catalogue réel des villes et ajuste les tarifs selon le nombre d’étapes.
- Suite PHPUnit exécutée contre une base MySQL `madar_test` isolée : 23 tests, 110 assertions, succès. `npm audit --omit=dev --audit-level=high` : aucune vulnérabilité signalée localement. CI GitHub `46742634481` : jobs test, conteneur et sécurité réussis sur le commit `f81afe2`. Les changements postérieurs à ce commit attendent encore leur CI.
- Tableau de bord : prévisualisation et confirmation d’annulation passager, annulation conducteur, occupation par segment et par arrêt, et formulaire d’avis passager après trajet terminé ajoutés. Parcours d’annulation et manifeste vérifiés dans Chromium mobile. Le total de revenu conducteur est calculé une fois par réservation ; l’invariant a trois assertions MySQL supplémentaires.
- Points de rencontre : le seed crée quatre points synthétiques identifiés comme démonstration, l’assistant conducteur charge les points du catalogue par ville et peut les affecter aux étapes ; deux exécutions successives du seed vérifiées. Un premier défaut de clé étrangère lié à des villes préexistantes a été corrigé en résolvant les villes par slug.
- Détail du trajet : aperçu schématique immédiat, tracé routier OSRM sur demande explicite, distance/durée et attribution ; réponses réussie et indisponible vérifiées en navigateur avec interception déterministe, sans trafic de test vers le service public.
- Back-office : six indicateurs, sept vues bornées aux vingt entrées récentes (utilisateurs, véhicules, trajets, réservations, paiements simulés, avis et audit), modération avec dialogue de confirmation. Rendu vérifié dans Chromium à 390 et 1440 px sans débordement ; accès `/admin` et mutation de modération refusés à un compte normal par deux assertions fonctionnelles supplémentaires.
- Profil : nom affiché modifiable dans l’espace personnel via `PATCH /api/me`, validation serveur, protection CSRF et entrée d’audit. Parcours navigateur vérifié à 390 px : modification, persistance après rechargement et restauration du compte de démonstration, sans erreur console ni débordement.

- Docker 29.4.3 et Compose v5.1.3 disponibles.
- GitHub CLI authentifié comme `nine11-tech`.
- Image PHP 8.4 construite avec installation Composer verrouillée.
- Compose MySQL 8.4 démarré et `/health/live` vérifié en HTTP 200.
- PHPUnit 11 exécuté dans PHP 8.4 : 23 tests, 110 assertions, succès.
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
- Release `v0.2.0` vérifiée : run GitHub Actions `46690801941` publié avec succès sur GHCR en `linux/amd64` et généré le SBOM ; ARM64 reste non validé.
- API booking list, prévisualisation d’annulation, détail public d’un trajet, manifeste conducteur par arrêt et audit opérationnel administrateur ajoutés et couverts par les tests fonctionnels.
- Meeting points, centre de notifications affiché dans l’espace personnel, token CSRF de session et rate limiting des mutations ajoutés ; le token manquant est vérifié par test fonctionnel.
- Analytics conducteur ajoutées : réservations, places vendues, revenu simulé et occupation par segment via `/api/driver/analytics`.
- Surfaces navigateur ajoutées : authentification `/auth`, réservation depuis le détail d’un trajet, assistant de publication `/driver/publish` et modération des avis dans `/admin`.

## P0 suivant

1. Enrichir les préférences de profil et rendre les avis conducteur → passager accessibles depuis l’interface.
2. Ajouter les mutations administratives justifiées (modération et contrôle de comptes) et la pagination au-delà des vingt entrées récentes.
3. Mesurer Lighthouse, vérifier l’accessibilité et finaliser le déploiement HTTPS réel.
