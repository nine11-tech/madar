# Matrice de traçabilité

| Exigence | Implémentation | Tests / preuve | État |
|---|---|---|---|
| Symfony 7.4 + PHP 8.2+ | `composer.json` | `composer validate`, CI | Ciblé |
| MySQL 8 + Doctrine | `composer.json`, Compose | migrations + intégration MySQL | À implémenter |
| Trajets multi-étapes | `Trip`, `TripStop`, `TripSegment` | unit/integration | Modèle défini |
| Portions sans surréservation | verrouillage segments | concurrence réelle MySQL | À implémenter |
| Annulation distincte | policy application | fonctionnels | À implémenter |
| Avis après trajet | policy review | autorisation | À implémenter |
| Nominatim + OSRM | adapters configurables | contrats mockés | À implémenter |
| Docker one-command | `compose.yaml` | smoke clean install | À implémenter |
| Documentation | `docs/`, `INSTALL.md` | revue manuelle | En cours |
