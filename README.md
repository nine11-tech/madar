# MADAR — مدار

**La route en commun.** Une plateforme de covoiturage régional au Maroc, pensée pour les trajets avec étapes.

[![CI](https://github.com/nine11-tech/madar/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/nine11-tech/madar/actions/workflows/ci.yml)
[Release v0.4.1](https://github.com/nine11-tech/madar/releases/tag/v0.4.1) · [Installation](INSTALL.md) · [Démonstration](docs/DEMO.md)

![Accueil de MADAR et son parcours 3D](docs/screenshots/landing-desktop.png)

## Réserver la bonne portion

Sur un trajet **Agadir → Essaouira → Marrakech → Casablanca**, un passager peut réserver uniquement Essaouira → Marrakech. Sa réservation occupe une place sur ce segment ; cette même capacité reste disponible sur les portions qui ne se chevauchent pas.

MADAR gère la publication des trajets, les points de rencontre, la recherche, les réservations de plusieurs places, les annulations et remboursements simulés. Les conducteurs disposent d’un manifeste et d’une vue de l’occupation ; les passagers retrouvent leurs voyages, notifications et avis dans leur espace personnel.

## Lancer la démonstration

Avec Docker et Docker Compose v2, depuis un clone du dépôt :

```bash
docker compose up -d --build
```

Ouvrir [localhost:8080](http://localhost:8080). Les migrations et les données de démonstration sont initialisées automatiquement. PHP, Composer, Node et MySQL ne sont pas nécessaires sur l’hôte.

Les [comptes de démonstration et instructions complètes](INSTALL.md) sont fournis dans le guide d’installation.

## L’interface

Du choix du trajet à sa publication, les écrans suivent le même parcours et la même identité visuelle. Les captures présentent des données de démonstration.

### Côté passager

Se connecter, rechercher un départ, puis consulter les étapes, les prix et les places disponibles sur chaque portion.

| Connexion et inscription | Recherche de trajets |
| --- | --- |
| [![Connexion et inscription](docs/screenshots/auth-desktop.png)](docs/screenshots/auth-desktop.png) | [![Résultats de recherche](docs/screenshots/search-desktop.png)](docs/screenshots/search-desktop.png) |

| Détail du trajet et disponibilité par segment | Carte du parcours |
| --- | --- |
| [![Étapes, conducteur et prix des portions](docs/screenshots/trip-desktop.png)](docs/screenshots/trip-desktop.png) | [![Carte Leaflet et points de rencontre](docs/screenshots/map-simulated-route.png)](docs/screenshots/map-simulated-route.png) |

La capture de la carte utilise une réponse OSRM simulée, explicitement signalée, et des tuiles OpenStreetMap attribuées.

### Côté conducteur

Choisir son véhicule, définir ses arrêts et retrouver ses trajets et réservations dans l’espace personnel.

| Publication d’un trajet | Tableau de bord |
| --- | --- |
| [![Assistant conducteur et sélection du véhicule](docs/screenshots/driver-publish-overview.png)](docs/screenshots/driver-publish-desktop.png) | [![Tableau de bord avec trajets et activité](docs/screenshots/dashboard-desktop.png)](docs/screenshots/dashboard-desktop.png) |

[Voir le formulaire complet : départ, étapes, arrivée et tarifs par portion](docs/screenshots/driver-publish-desktop.png).

### Sur mobile

Consulter un trajet ou en publier un depuis son téléphone.

<table>
  <tr>
    <th>Détail du trajet</th>
    <th>Publication conducteur</th>
  </tr>
  <tr>
    <td align="center" valign="top"><a href="docs/screenshots/trip-mobile.png"><img src="docs/screenshots/trip-mobile.png" alt="Itinéraire et conducteur sur mobile" width="260"></a></td>
    <td align="center" valign="top"><a href="docs/screenshots/driver-publish-mobile.png"><img src="docs/screenshots/driver-publish-mobile-overview.png" alt="Choix du départ et des étapes sur mobile" width="260"></a></td>
  </tr>
</table>

## Architecture

Un monolithe modulaire **Symfony 7.4 · PHP 8.4 · MySQL 8.4**, avec Twig, JavaScript, Three.js et Leaflet.

```mermaid
flowchart LR
    Browser["Navigateur · Twig / JavaScript"] --> App["Symfony · services métier"]
    App --> Doctrine["Doctrine ORM / DBAL"]
    Doctrine --> DB[("MySQL · inventaire et historique")]
    App --> Geo["Nominatim / OSRM · cache et repli"]
```

Doctrine ORM prend en charge les villes, utilisateurs et véhicules. Le moteur de réservation utilise des transactions DBAL et des verrous MySQL pour contrôler chaque segment, avec montants en centimes et clés d’idempotence. Paiement simulé, audit et notification de réservation sont écrits dans la même transaction.

[Architecture détaillée](docs/ARCHITECTURE.md) · [Modèle de données](docs/MODELE.md) · [Décisions métier](docs/DECISIONS.md)

## Vérifier le projet

```bash
docker compose -p madar_verification -f compose.test.yaml up --build --abort-on-container-exit --exit-code-from test
```

Ce profil utilise une base isolée et exécute les migrations, la validation Doctrine, PHPUnit et la course à la dernière place entre deux processus MySQL indépendants.

**Release v0.4.1 : 33 tests, 179 assertions ; une seule réservation gagnante dans le scénario concurrent.** [CI vérifiée](https://github.com/nine11-tech/madar/actions/runs/46970655846) · [Image GHCR et SBOM](https://github.com/nine11-tech/madar/actions/runs/46970655737) · [Stratégie de test](docs/TESTING.md)

## EMC PFE Challenge 2026

**Sujet 3 — Plateforme de covoiturage régional.** Le périmètre et les preuves sont détaillés dans la [matrice des exigences](docs/REQUIREMENTS.md).

| Niveau | Livré |
| --- | --- |
| 1 · Modéliser | Modèle, migrations, fixtures et administration ; gestion administrative limitée |
| 2 · Règles | Réservation par segment, concurrence, idempotence, annulations et avis |
| 3 · Produit | Parcours passager et conducteur, profils, manifeste et interface responsive |
| 4 · API externe | Géocodage explicite, routage, tarif par distance et carte ; tests avec fournisseurs simulés |
| 5 · Livrer | Démarrage Docker reproductible, CI, image GHCR et SBOM |

Les paiements sont simulés. Aucun déploiement externe ni validation ARM64 n’est revendiqué. L’usage des fournisseurs géospatiaux en production reste à configurer ; leur disponibilité en direct n’a pas été vérifiée par un smoke test public.

[Sécurité](docs/SECURITY.md) · [Déploiement](docs/DEPLOYMENT.md) · [Usage de l’IA](docs/AI-USAGE.md)
