<?php

declare(strict_types=1);

namespace App\Application\Trip;

use Doctrine\DBAL\Connection;

final class DriverAnalyticsService
{
    public function __construct(private readonly Connection $connection) {}

    /** @return array{trips: int, confirmed_bookings: int, seats_sold: int, revenue_minor_units: int, segments: list<array<string, mixed>>} */
    public function forDriver(string $driverId): array
    {
        $summary = $this->connection->fetchAssociative(<<<'SQL'
SELECT
  (SELECT COUNT(*) FROM trips WHERE driver_id = ?) AS trips,
  (SELECT COUNT(*) FROM bookings b JOIN trips t ON t.id = b.trip_id WHERE t.driver_id = ? AND b.status IN ('confirmed', 'completed')) AS confirmed_bookings,
  (SELECT COALESCE(SUM(bs.quantity), 0) FROM booking_segments bs JOIN bookings b ON b.id = bs.booking_id JOIN trips t ON t.id = b.trip_id WHERE t.driver_id = ? AND b.status IN ('confirmed', 'completed')) AS seats_sold,
  (SELECT COALESCE(SUM(b.total_minor_units), 0) FROM bookings b JOIN trips t ON t.id = b.trip_id WHERE t.driver_id = ? AND b.status IN ('confirmed', 'completed')) AS revenue_minor_units
SQL, [$driverId, $driverId, $driverId, $driverId]);

        $segments = $this->connection->fetchAllAssociative(<<<'SQL'
SELECT t.id AS trip_id, ts.sequence_no, c1.name AS origin_name, c2.name AS destination_name,
       ts.capacity,
       COALESCE(SUM(CASE WHEN b.status IN ('confirmed', 'completed') THEN bs.quantity ELSE 0 END), 0) AS seats_sold,
       ts.price_minor_units
FROM trips t
JOIN trip_segments ts ON ts.trip_id = t.id
JOIN trip_stops s1 ON s1.id = ts.origin_stop_id
JOIN trip_stops s2 ON s2.id = ts.destination_stop_id
JOIN cities c1 ON c1.id = s1.city_id
JOIN cities c2 ON c2.id = s2.city_id
LEFT JOIN booking_segments bs ON bs.segment_id = ts.id
LEFT JOIN bookings b ON b.id = bs.booking_id
WHERE t.driver_id = ?
GROUP BY t.id, ts.id, ts.sequence_no, c1.name, c2.name, ts.capacity, ts.price_minor_units
ORDER BY t.departure_at DESC, ts.sequence_no
LIMIT 100
SQL, [$driverId]);

        foreach ($segments as &$segment) {
            $segment['sequence_no'] = (int) $segment['sequence_no'];
            $segment['capacity'] = (int) $segment['capacity'];
            $segment['seats_sold'] = (int) $segment['seats_sold'];
            $segment['available_seats'] = $segment['capacity'] - $segment['seats_sold'];
            $segment['price_minor_units'] = (int) $segment['price_minor_units'];
        }
        unset($segment);

        return [
            'trips' => (int) ($summary['trips'] ?? 0),
            'confirmed_bookings' => (int) ($summary['confirmed_bookings'] ?? 0),
            'seats_sold' => (int) ($summary['seats_sold'] ?? 0),
            'revenue_minor_units' => (int) ($summary['revenue_minor_units'] ?? 0),
            'segments' => $segments,
        ];
    }
}
