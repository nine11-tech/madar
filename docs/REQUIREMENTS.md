# Matrice de traçabilité

| Exigence | Implémentation | Tests / preuve | État |
|---|---|---|---|
| Symfony 7.4 + PHP 8.2+ | `composer.json`, `Dockerfile` | Composer validation + CI hosted | Vérifié |
| MySQL 8 + Doctrine | `composer.json`, `compose.yaml`, `migrations/` | migrations + intégration MySQL + CI | Vérifié |
| Trajets multi-étapes | `DriverTripService`, `trip_stops`, `trip_segments` | API driver + tests fonctionnels | Vérifié |
| Portions sans surréservation | `BookingService` verrouillage transactionnel | tests MySQL de portions/idempotence ; concurrence manuelle | Vérifié |
| Annulation distincte | `BookingService`, `DriverTripService` | remboursement simulé et autorisation | Vérifié |
| Avis après trajet | `ReviewService` | participants, trajet terminé, unicité | Vérifié |
| Nominatim + OSRM | `RoutePlanner`, `RouteController` | contrats MockHttpClient + cache + fallback | Vérifié en mock |
| Docker one-command | `Dockerfile`, `compose.yaml` | Compose local, health live/ready, CI image smoke | Vérifié |
| Documentation | `docs/`, `INSTALL.md`, `README.md` | présence et cohérence revues | En cours de finalisation |
| Espace passager/conducteur | `/dashboard`, `/api/me`, `/api/driver/*` | rendu personnalisé + API | Partiel, actions avancées restantes |
| Administration sécurisée | `/api/admin/overview`, `ROLE_ADMIN` | test négatif normal user + succès admin | Partiel, modération UI restante |
| Sécurité supply chain | `composer audit`, CI | audit Composer hébergé sans avis | Partiel, secret/image scans à compléter |
