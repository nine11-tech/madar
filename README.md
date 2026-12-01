# MADAR — مدار

**La route en commun.** Une plateforme de covoiturage régional marocain, conçue autour de la réservation fiable de portions de trajets multi-étapes.

Projet EMC PFE Challenge 2026 — **Sujet 3 : Plateforme de covoiturage régional**.

![Accueil MADAR sur desktop, parcours 3D entre villes](docs/screenshots/landing-desktop.png)

## État actuel

Le socle Symfony 7.4, la réservation transactionnelle par segments, l’annulation/remboursement simulé, les avis participants, la publication conducteur, les meeting points, le routage configurable, les notifications, l’espace personnel, une vue opérationnelle administrateur et le packaging Compose sont implémentés. La page d’accueil propose un parcours 3D qui suit les villes au défilement. Le détail affiche un tracé routier sur demande ; le dashboard permet l’annulation avec aperçu, le manifeste et les avis passager après trajet. L’administration présente des vues bornées des principales entités et permet de modérer les avis. Les preuves courantes et les limites sont maintenues dans [docs/STATUS.md](docs/STATUS.md).

## Lancer le projet

```bash
docker compose up -d --build
```

Voir [INSTALL.md](INSTALL.md) pour les prérequis, migrations, données de démonstration et vérifications.

Le rendu 3D est construit avec Three.js et esbuild pendant `docker compose build`. Une illustration statique prend le relais si WebGL est indisponible ; les mouvements suivent la préférence système de réduction des animations. [Voir aussi l’écran de connexion](docs/screenshots/auth-desktop.png).

## Documentation

- [Modèle de données](docs/MODELE.md)
- [Décisions métier](docs/DECISIONS.md)
- [Matrice de traçabilité](docs/REQUIREMENTS.md)
- [État vérifié](docs/STATUS.md)
- [Analyse concurrentielle](docs/COMPETITIVE-ANALYSIS.md)
- [Architecture](docs/ARCHITECTURE.md)
- [Sécurité](docs/SECURITY.md)
- [Installation](INSTALL.md)
- [Déploiement](docs/DEPLOYMENT.md)
- [Tests](docs/TESTING.md)

## Principes

Symfony 7.4, PHP 8.2+, MySQL 8.4, Doctrine ORM/migrations, modular monolith, argent en centimes, capacité autoritative en base et transactions avec verrouillage déterministe.
