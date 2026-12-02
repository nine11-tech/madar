# MADAR — état vérifié

Dernière mise à jour : 2026-12-02. Dernier incrément P0 vérifié : `8634cef` ; CI [46966109296](https://github.com/nine11-tech/madar/actions/runs/46966109296) verte. Un correctif de modération est en cours de vérification avant une nouvelle release.

La carte Leaflet a été vérifiée dans Chromium avec une réponse OSRM déterministe et des tuiles OSM : tracé et marqueurs alignés, aucune erreur JavaScript, aucun débordement horizontal. Le défaut visuel trouvé venait d'une règle CSS du schéma SVG appliquée aussi au SVG interne de Leaflet ; la règle cible désormais uniquement le schéma de repli. L'assistant conducteur a été testé à 1440 et 390 px dans un clone isolé, avec véhicule, ville et point de rencontre sélectionnés et publication réelle d'un trajet. L'image de l'interface et les captures correspondantes sont conservées dans `docs/screenshots/`.

Le durcissement final aligne l’aperçu routier, les suggestions tarifaires et le détail sur les points de rencontre sélectionnés ; il rend le seed ordinaire non destructif, et place paiement simulé, audit et notification de réservation dans la transaction. La suite isolée MySQL a passé 32 tests et 176 assertions, le schéma Doctrine et la course à la dernière place.

Le durcissement du 2 décembre ajoute Leaflet lazy-loadé avec tuiles OpenStreetMap attribuées, géocodage Nominatim explicite dans la publication conducteur, persistance des coordonnées sélectionnées, cible Docker sans `.env` requis et filtrage ORM `cities`/`users` validé. La carte conserve le SVG comme repli.

## Vérifié

- Sources officielles EMC lues : `README.md`, `md/00-demarche.md` et les quatre sujets.
- Sujet 3 sélectionné exclusivement.
- Date limite identifiée : 2 décembre 2026 à 22h00, heure du Maroc.
- Dépôt applicatif isolé initialisé sous `madar/`.
- Cible technique définie : Symfony 7.4, PHP 8.2+, MySQL 8.4, Doctrine.

## Vérification d’environnement (2026-12-01)

- Refonte visuelle : scène Three.js plein écran avec caméra liée au défilement entre Agadir, Essaouira, Marrakech et Casablanca ; fond continu, illustration SVG de secours si WebGL manque et préférence `prefers-reduced-motion` respectée. Connexion et inscription réunies dans un seul panneau à bascule. Recherche, détail et réservation, publication conducteur, dashboard et administration revus dans Chromium aux largeurs 320, 375, 390, 768, 1024, 1440 et 1920 px ; aucun débordement horizontal ni erreur console de page observés sur les écrans publics. La politique CSP autorise les scripts externes nécessaires et les scripts inline explicitement approuvés par empreinte SHA-256.
- Parcours navigateur mobile vérifié : connexion conducteur, publication d’un trajet, sélection d’une portion par un passager, aperçu à 35 DH et confirmation de réservation. L’interface de publication utilise le catalogue réel des villes et ajuste les tarifs selon le nombre d’étapes.
- Suite PHPUnit exécutée contre une base MySQL `madar_test` isolée : 33 tests, 179 assertions, succès après migration de modération. `npm audit --omit=dev --audit-level=high` : aucune vulnérabilité signalée lors du précédent contrôle local. La CI de la release précédente est `46966109296`; le nouveau commit doit obtenir sa propre exécution verte.
- Tableau de bord : prévisualisation et confirmation d’annulation passager, annulation conducteur, occupation par segment et par arrêt, et formulaire d’avis passager après trajet terminé ajoutés. Parcours d’annulation et manifeste vérifiés dans Chromium mobile. Le total de revenu conducteur est calculé une fois par réservation ; l’invariant a trois assertions MySQL supplémentaires.
- Points de rencontre : le seed crée quatre points synthétiques identifiés comme démonstration, l’assistant conducteur charge les points du catalogue par ville et peut les affecter aux étapes ; deux exécutions successives du seed vérifiées. Un premier défaut de clé étrangère lié à des villes préexistantes a été corrigé en résolvant les villes par slug.
- Détail du trajet : aperçu schématique immédiat, tracé routier OSRM sur demande explicite, distance/durée et attribution ; réponses réussie et indisponible vérifiées en navigateur avec interception déterministe, sans trafic de test vers le service public. La suggestion de tarif conducteur applique 0,35 DH/km par tronçon, avec minimum 10 DH et fallback sur clic explicite.
- Back-office : six indicateurs, sept vues bornées aux vingt entrées récentes (utilisateurs, véhicules, trajets, réservations, paiements simulés, avis et audit), modération avec dialogue de confirmation et annulation de trajet avec audit, remboursement simulé et notifications. Rendu vérifié dans Chromium à 390 et 1440 px sans débordement ; `/admin`, lecture/marquage des notifications et succès/échec mockés du tarif routier vérifiés sur mobile, sans erreur console.
- Profil : nom affiché modifiable dans l’espace personnel via `PATCH /api/me`, validation serveur, protection CSRF et entrée d’audit. Parcours navigateur vérifié à 390 px : modification, persistance après rechargement et restauration du compte de démonstration, sans erreur console ni débordement.

- Docker 29.4.3 et Compose v5.1.3 disponibles.
- GitHub CLI authentifié comme `nine11-tech`.
- Image PHP 8.4 construite avec installation Composer verrouillée.
- Compose MySQL 8.4 démarré et `/health/live` vérifié en HTTP 200.
- PHPUnit 11 exécuté dans PHP 8.4 : 32 tests, 176 assertions, succès.
- Migrations MySQL exécutées sur Compose : statut des migrations `6`, avec catalogue `City` géré par Doctrine ORM ; `schema_filter` et `doctrine:schema:validate` passent localement.
- Démonstration reproductible de concurrence : deux processus PHP et connexions MySQL indépendants, une seule réservation de la dernière place acceptée ; le script est `scripts/concurrency-final-seat.php`.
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
- Clone frais du commit poussé `0d0ed8a` vérifié dans un projet Compose isolé `madar_e2e_check` sur le port `18082` : 3 inscriptions, publication conducteur à 4 arrêts, recherche, réservations sur deux portions non chevauchantes (Essaouira→Marrakech, quantité 2, 80 DH ; Agadir→Essaouira, quantité 2, 60 DH), contrôles d’accès, manifeste, annulations idempotentes, annulation admin avec 2 réservations annulées et 2 remboursements simulés, notifications, clôture, avis dans les deux sens, rejet des doublons et modération avec audit. 49 écrans rendus aux largeurs 320–1920 px sans débordement ni erreur de page ; scan axe WCAG sur 7 pages clés sans violation après correction de contraste admin. Projet et volume jetables nettoyés ; cette vérification ne couvre pas tous les parcours possibles.
- Release `v0.2.0` vérifiée : run GitHub Actions `46690801941` publié avec succès sur GHCR en `linux/amd64` et généré le SBOM ; ARM64 reste non validé.
- API booking list, prévisualisation d’annulation, détail public d’un trajet, manifeste conducteur par arrêt et audit opérationnel administrateur ajoutés et couverts par les tests fonctionnels.
- Meeting points, centre de notifications complet avec liste et marquage comme lu, token CSRF de session et rate limiting des mutations ajoutés ; le token manquant est vérifié par test fonctionnel.
- Analytics conducteur ajoutées : réservations, places vendues, revenu simulé et occupation par segment via `/api/driver/analytics`.
- Surfaces navigateur ajoutées : authentification `/auth`, réservation depuis le détail d’un trajet, assistant de publication `/driver/publish` et modération des avis dans `/admin`.
- Lint Twig exécuté avec succès.
- Audit Lighthouse mobile exécuté dans Chromium 159 sur Moto G Power 2022 : score 100 dans les quatre catégories ; LCP 1,4 s, CLS 0,002 et TBT 0 ms.
- Audit Lighthouse desktop local headless exécuté dans Chromium 159 : performance, accessibilité, bonnes pratiques et SEO à 100 ; LCP 0,3 s, CLS 0,008 et TBT 0 ms. Rapports bruts conservés dans le dossier privé `madar-submission/`.
- Smoke test HTTPS local et jetable avec FPM/Caddy vérifié, ainsi que sauvegarde et restauration vérifiées localement.
- Démarrage de la démonstration vérifié avec une seule commande.

## Limites restantes

- Les mesures Lighthouse et les CWV rapportés ici sont des mesures de laboratoire locales dans l’environnement indiqué. Les CWV de production réelle et les données de terrain restent non testés.
- Le déploiement HTTPS externe et les performances observées par de vrais utilisateurs restent à valider hors de l’environnement local jetable.
