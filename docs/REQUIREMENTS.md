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
| Documentation | `docs/`, `INSTALL.md`, `README.md` | présence et cohérence revues | Vérifié pour le périmètre livré |
| Espace passager/conducteur | `/dashboard`, `/api/me`, `/api/bookings`, `/api/driver/*`, assistant `/driver/publish` | publication, réservation, annulation, manifeste vérifiés en navigateur mobile ; avis participant vérifié par test | Partiel, avis conducteur et préférences profil UI restantes |
| Administration sécurisée | `/api/admin/overview`, `/api/admin/audit-events`, `/api/admin/reviews`, `ROLE_ADMIN` et `/admin` | refus page/mutation pour utilisateur normal ; sept vues d’oversight vérifiées en navigateur | Partiel, mutations administratives et pagination restantes |
| Sécurité supply chain | `composer audit`, Gitleaks, Trivy CI | dernier run hosted passé | Vérifié |
| CSRF et limitation mutations | `ApiCsrfSubscriber`, `ApiRateLimitSubscriber` | test 419 sans token + CI | Vérifié |
| Meeting points | `meeting_points`, optional `trip_stops.meeting_point_id`, city endpoint et assistant conducteur | migration, seed répété, sélection UI par ville, publication validation | Vérifié localement |
| Notifications | `notifications`, `NotificationService`, `/api/notifications` | booking confirmation and list functional assertion | Partiel, UI de lecture complète restante |
| Audit events | `audit_events`, `AuditEventLogger`, admin API/page | events written by mutations and admin visibility | Vérifié pour events métier |
| Expérience visuelle adaptative | `templates/home`, `assets/route-scene.js`, `public/facelift.css`, formulaires web | Chromium 320 à 1920 px, scènes au défilement et fallback WebGL vérifiés localement | Vérifié localement ; audit Lighthouse à faire |
| Tracé routier | `public/route-preview.js`, `/api/route/preview`, `RoutePlanner` | réponses OSRM réussie et indisponible interceptées dans Chromium ; contrat fournisseur mocké en test | Vérifié en mock ; fournisseur réel à valider |
