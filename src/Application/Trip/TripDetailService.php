<?php

declare(strict_types=1);

namespace App\Application\Trip;

use Doctrine\DBAL\Connection;

final class TripDetailService
{
    public function __construct(private readonly Connection $connection) {}

    /** @return array<string, mixed>|null */
    public function find(string $tripId): ?array
    {
        $trip = $this->connection->fetchAssociative(<<<'SQL'
SELECT t.id, t.status, t.departure_at, t.driver_id, u.display_name AS driver_name,
       v.make, v.model, v.color, v.seat_count
FROM trips t JOIN users u ON u.id = t.driver_id
LEFT JOIN vehicles v ON v.id = t.vehicle_id
WHERE t.id = ?
SQL, [$tripId]);
        if ($trip === false) {
            return null;
        }

        $stops = $this->connection->fetchAllAssociative(<<<'SQL'
SELECT s.position, s.arrival_at, s.departure_at, c.name, c.slug, COALESCE(mp.latitude, c.latitude) AS latitude, COALESCE(mp.longitude, c.longitude) AS longitude, mp.label AS meeting_point_label, mp.address AS meeting_point_address
FROM trip_stops s JOIN cities c ON c.id = s.city_id
LEFT JOIN meeting_points mp ON mp.id = s.meeting_point_id
WHERE s.trip_id = ? ORDER BY s.position
SQL, [$tripId]);
        $segments = $this->connection->fetchAllAssociative(<<<'SQL'
SELECT ts.sequence_no, ts.price_minor_units, ts.capacity,
       ts.capacity - COALESCE(SUM(CASE WHEN b.status IN ('confirmed', 'completed') THEN bs.quantity ELSE 0 END), 0) AS available_seats
FROM trip_segments ts
LEFT JOIN booking_segments bs ON bs.segment_id = ts.id
LEFT JOIN bookings b ON b.id = bs.booking_id
WHERE ts.trip_id = ? GROUP BY ts.id, ts.sequence_no, ts.price_minor_units, ts.capacity ORDER BY ts.sequence_no
SQL, [$tripId]);

        return ['trip' => $trip, 'stops' => $stops, 'segments' => $segments];
    }
}
