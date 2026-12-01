# MADAR — مدار

**La route en commun.** Une plateforme de covoiturage régional marocain, conçue autour de la réservation fiable de portions de trajets multi-étapes.

Projet EMC PFE Challenge 2026 — **Sujet 3 : Plateforme de covoiturage régional**.

## État actuel

Le dépôt est initialisé avec le socle Symfony 7.4 ciblé, le modèle métier et la stratégie de réservation documentés. L’implémentation est poursuivie par tranches verticales ; les niveaux ne sont marqués terminés qu’après tests et vérification.

## Lancer le projet

```bash
docker compose up -d --build
```

Voir [INSTALL.md](INSTALL.md) pour les prérequis, migrations, données de démonstration et vérifications.

## Documentation

- [Modèle de données](docs/MODELE.md)
- [Décisions métier](docs/DECISIONS.md)
- [Matrice de traçabilité](docs/REQUIREMENTS.md)
- [État vérifié](docs/STATUS.md)
- [Analyse concurrentielle](docs/COMPETITIVE-ANALYSIS.md)

## Principes

Symfony 7.4, PHP 8.2+, MySQL 8.4, Doctrine ORM/migrations, modular monolith, argent en centimes, capacité autoritative en base et transactions avec verrouillage déterministe.
