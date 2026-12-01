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

## Indexation prévue

- `trip(status, departure_at)` pour la recherche.
- `trip_stop(trip_id, position)` avec unicité de position.
- `trip_segment(trip_id, sequence)` avec unicité de séquence.
- `booking(trip_id, status)` et `booking(passenger_id, status)`.
- `booking_segment(segment_id, booking_id)` pour les agrégats de capacité.
- Unicités d’idempotence par `(user_id, operation, key)` et de review par `(trip_id, author_id, recipient_id)`.

## Argent et temps

Les montants sont des entiers en centimes MAD. Les dates sont stockées en UTC et présentées avec `Africa/Casablanca`.
