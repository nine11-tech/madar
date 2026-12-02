# MADAR — مدار

**La route en commun.** MADAR est une plateforme de covoiturage régional marocain, conçue pour réserver de façon fiable des portions de trajets multi-étapes.

Projet EMC PFE Challenge 2026 — **Sujet 3 : Plateforme de covoiturage régional**.

![Accueil MADAR sur desktop, parcours 3D entre villes](docs/screenshots/landing-desktop.png)

## État du projet

| Niveau / capacité | État | Périmètre vérifié |
| --- | --- | --- |
| Socle applicatif | ✅ Vérifié | Symfony 7.4, PHP 8.2+, Doctrine, MySQL 8.4, monolithe modulaire |
| Recherche et détail de trajet | ✅ Vérifié | Recherche publique, trajets multi-étapes, portions disponibles, détail et aperçu |
| Réservation par segment | ✅ Vérifié | Capacité par segment, transactions, idempotence, concurrence et remboursements simulés |
| Parcours conducteur | ✅ Vérifié | Véhicule, publication, étapes, tarifs par portion, manifeste et annulation |
| Comptes et espace personnel | ✅ Vérifié | Authentification, profil, dashboard, notifications et avis après trajet |
| Administration | ✅ Vérifié sur le périmètre démontré | `/admin`, annulation de trajet avec audit/remboursement/notifications, modération et vues opérationnelles ; pagination et couverture de production restent limitées |
| Routage et géospatial | 🟡 Partiel | Adaptateurs Nominatim/OSRM, cache et fallback testés ; fournisseur de production à configurer |
| UI responsive et 3D | ✅ Vérifié localement | Publication conducteur et carte revues dans Chromium sur desktop et mobile ; anciens résultats Lighthouse conservés dans le dossier de soumission, sans extrapolation à cette version |
| Déploiement production | 🟡 Préparé, non déployé | Compose production et garde-fous présents ; aucun déploiement externe réel effectué |

Suite locale vérifiée sur MySQL : **32 tests / 176 assertions**. CI de référence : [GitHub Actions `46964005758`](https://github.com/nine11-tech/madar/actions/runs/46964005758), commit `91eb908` (tests, sécurité et smoke HTTP avec base réussis). La [dernière release](https://github.com/nine11-tech/madar/releases/latest) publie l’image et le SBOM ; son commit peut précéder la branche principale pendant la préparation de la release finale. Le profil de test Docker reproduit migrations, validation Doctrine, PHPUnit et concurrence depuis un clone sans dépendances hôtes.

### Écrans réels

| Recherche | Publication conducteur |
| --- | --- |
| ![Recherche de trajets MADAR](docs/screenshots/search-desktop.png) | ![Assistant de publication conducteur](docs/screenshots/driver-publish-desktop.png) |

| Carte routière | Publication sur mobile |
| --- | --- |
| ![Carte Leaflet du trajet avec réponse OSRM simulée pour la capture](docs/screenshots/map-simulated-route.png) | ![Assistant conducteur sur mobile](docs/screenshots/driver-publish-mobile.png) |

La capture de la carte utilise une réponse OSRM **simulée** et des tuiles OpenStreetMap attribuées ; elle vérifie le rendu sans présenter une réponse réseau simulée comme un appel fournisseur en direct.

## Démarrage local

Prérequis : Docker et Docker Compose v2.

```bash
docker compose up -d --build
```

Cette commande construit l’image, démarre MySQL, attend sa disponibilité, applique les migrations et charge les données de démonstration. L’application est disponible à [http://localhost:8080](http://localhost:8080).

Comptes de démonstration :

- `demo-driver@madar.local`
- `demo-passenger@madar.local`
- `demo-admin@madar.local` (administration)
- Mot de passe conducteur/passager : `MadarDemo2026!`
- Mot de passe administrateur : `MadarAdminDemo2026!`

Ces identifiants sont réservés à la démonstration locale. Le seed est refusé hors de `APP_ENV=demo`. Voir [INSTALL.md](INSTALL.md) pour les vérifications, le routage et les opérations ponctuelles.

## Architecture et flux principaux

MADAR est un monolithe modulaire : les contrôleurs adaptent HTTP, les services d’application portent les cas d’usage, le domaine applique les règles métier et Doctrine persiste dans MySQL. Le cache Symfony évite les appels géospatiaux répétés ; Nominatim et OSRM sont encapsulés derrière des adaptateurs configurés.

Flux clés :

- Un conducteur publie un véhicule puis un trajet composé d’étapes ; la capacité et le prix sont propagés aux portions.
- Un passager recherche un trajet, choisit une portion et réserve dans une transaction verrouillée ; une place ne peut pas être vendue deux fois.
- Une annulation libère uniquement les portions concernées et produit un remboursement simulé idempotent.
- L’administration peut annuler un trajet avec audit, remboursement simulé et notifications aux personnes concernées ; le centre de notifications permet de tout consulter et de marquer les messages comme lus.
- Une suggestion de tarif routier est calculée par tronçon OSRM à **0,35 DH/km, minimum 10 DH**, sur clic explicite du conducteur ; le tarif saisi reste le fallback si le fournisseur échoue.
- L’aperçu et le détail routiers utilisent les coordonnées des points de rencontre sélectionnés ; les coordonnées de ville servent de repli lorsqu’aucun point n’est choisi.
- Après le trajet, les participants autorisés peuvent déposer un avis ; l’administration peut modérer les avis.
- Le détail peut demander explicitement un tracé OSRM ; la réponse est mise en cache et l’indisponibilité du fournisseur est signalée honnêtement.
- Le détail peut charger à la demande une carte Leaflet avec zoom, déplacement, étapes et géométrie OSRM ; si les tuiles ou le fournisseur échouent, le schéma SVG accessible reste affiché.
- Le conducteur peut rechercher explicitement un lieu précis via Nominatim, sélectionner le résultat marocain et l’enregistrer comme point de rencontre du nouvel arrêt. Il n’y a pas d’autocomplétion publique.
- Le catalogue de villes, la lecture d’identité et la création/lecture des véhicules utilisent Doctrine ORM (`CityRepository`, `UserRepository`, `VehicleRepository`). Les écritures transactionnelles de réservation restent DBAL pour le verrouillage explicite ; `schema_filter` protège les tables encore détenues par les migrations SQL.

Voir [l’architecture détaillée](docs/ARCHITECTURE.md) et le [modèle de données](docs/MODELE.md).

## Documentation

- [Installation et démonstration](INSTALL.md) · [Démo](docs/DEMO.md)
- [État vérifié](docs/STATUS.md) · [Tests](docs/TESTING.md)
- [Architecture](docs/ARCHITECTURE.md) · [Décisions métier](docs/DECISIONS.md)
- [Matrice des exigences](docs/REQUIREMENTS.md)
- [Déploiement](docs/DEPLOYMENT.md) · [Runbook](docs/RUNBOOK.md)
- [Sécurité](docs/SECURITY.md) · [Modèle de menace](docs/THREAT-MODEL.md)
- [Analyse concurrentielle](docs/COMPETITIVE-ANALYSIS.md) · [Performance](docs/PERFORMANCE.md)

## Limites connues

- Il n’existe **aucun déploiement externe réel** provisionné ou exploité par ce dépôt.
- Un HTTPS local jetable avec PHP-FPM/Caddy ainsi qu’un test de sauvegarde/restauration ont été vérifiés ; le DNS, la supervision et le dimensionnement restent à valider dans l’infrastructure cible.
- Le routage de production doit utiliser des fournisseurs approuvés ou auto-hébergés ; les endpoints publics de démonstration ne constituent pas une configuration de production.
- Le seed et les secrets du profil Compose local sont destinés à la démonstration et ne doivent pas être exposés à Internet.
- ARM64 n’est pas validé par le runner CI utilisé. Ces vérifications locales ne constituent pas un déploiement externe exploité. Le détail propose une carte Leaflet chargée à la demande avec attribution OpenStreetMap et conserve le SVG comme repli si le fournisseur échoue.

## Principes techniques

Symfony 7.4, PHP 8.2+, MySQL 8.4, Doctrine ORM/migrations, modular monolith, montants en centimes, capacité autoritative en base et transactions avec verrouillage déterministe.
