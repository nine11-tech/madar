# Modèle de données

```mermaid
erDiagram
  USER ||--o{ VEHICLE : owns
  USER ||--o{ TRIP : drives
  TRIP ||--|{ TRIP_STOP : contains
  CITY ||--o{ TRIP_STOP : identifies
  TRIP_STOP ||--o{ TRIP_SEGMENT : starts
  TRIP_STOP ||--o{ TRIP_SEGMENT : ends
  USER ||--o{ BOOKING : makes
  TRIP ||--o{ BOOKING : receives
  BOOKING ||--|{ BOOKING_SEGMENT : allocates
  TRIP_SEGMENT ||--o{ BOOKING_SEGMENT : inventory
  BOOKING ||--|| SIMULATED_PAYMENT : paid_by
  USER ||--o{ REVIEW : authors
  USER ||--o{ REVIEW : receives
```

## Invariant centrale

Pour une réservation `[origin, destination)` la quantité demandée doit être disponible sur **tous** les segments sélectionnés. Le service verrouille les lignes `trip_segment` dans l’ordre croissant avant de relire les allocations actives, puis crée les `booking_segment` dans la même transaction.

La migration concrète est `migrations/Version20261201140000.php`. Elle crée les tables `users`, `cities`, `trips`, `trip_stops`, `trip_segments`, `bookings`, `booking_segments`, `simulated_payments` et `idempotency_records`. Les allocations annulées restent dans l’historique ; elles ne sont simplement plus comptées dans la disponibilité.

> **Schéma et migrations — avertissement important.** Les migrations DBAL restent propriétaires de la création et de l’évolution du schéma, y compris les transactions d’inventaire. Doctrine ORM mappe `City` et `User` pour la lecture, ainsi que `Vehicle` pour la création et la lecture via `VehicleService`/`VehicleRepository` ; les écritures de réservation restent DBAL pour verrouiller les lignes MySQL. `doctrine.dbal.schema_filter` compare les tables ORM `cities`, `users`, `vehicles` et `doctrine_migration_versions`, et exclut les tables transactionnelles encore gérées par migrations SQL. N’exécutez **jamais** `doctrine:schema:update` (avec ou sans `--force`) : utilisez exclusivement `doctrine:migrations:migrate`.

`App\Application\Booking\BookingService` verrouille la clé d’idempotence puis le trajet, et relit les segments dans l’ordre `sequence_no`. La capacité est relue sous verrou avant l’écriture de la réservation, de son paiement simulé, de l’audit et de la notification dans la même transaction. Une répétition renvoie l’état **actuel** de la réservation sans recréer de paiement ni de notification.

## Indexation prévue

- `trip(status, departure_at)` pour la recherche.
- `trip_stop(trip_id, position)` avec unicité de position.
- `trip_segment(trip_id, sequence)` avec unicité de séquence.
- `booking(trip_id, status)` et `booking(passenger_id, status)`.
- `booking_segment(segment_id, booking_id)` pour les agrégats de capacité.
- Unicités d’idempotence par `(user_id, operation, key)` et de review par `(trip_id, author_id, recipient_id)`.

## Argent et temps

Les montants sont des entiers en centimes MAD. Les dates sont stockées en UTC et présentées avec `Africa/Casablanca`.
L’heure de départ du trajet doit être exactement celle du premier arrêt (arrivée et départ) ; `DriverTripService` rejette une publication incohérente. Les arrêts suivants doivent conserver un ordre temporel croissant.

Les migrations complémentaires ajoutent `audit_events` (événements opérationnels immuables), `meeting_points` (points nommés rattachés à une ville, référencés optionnellement par un arrêt), `notifications` (messages privés avec état de lecture) et `reviews.moderation_status` (`visible` ou `moderated`). Une modération masque un avis des profils et des agrégats publics tout en conservant la ligne et son unicité `(trip_id, author_id, recipient_id)`. Elles sont versionnées dans `Version20261201170000`, `Version20261201171000`, `Version20261201172000` et `Version20261202210000`.
