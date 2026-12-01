<?php

declare(strict_types=1);

namespace App\Application\Booking;

use Doctrine\DBAL\Connection;

final class BookingListService
{
    public function __construct(private readonly Connection $connection) {}

    /** @return list<array<string, mixed>> */
    public function forPassenger(string $passengerId): array
    {
        return $this->connection->fetchAllAssociative(<<<'SQL'
SELECT b.id, b.trip_id, b.status, b.quantity, b.total_minor_units, b.created_at,
       t.departure_at, u.display_name AS driver_name,
       origin.name AS origin_name, destination.name AS destination_name
FROM bookings b
JOIN trips t ON t.id = b.trip_id
JOIN users u ON u.id = t.driver_id
JOIN trip_stops origin_stop ON origin_stop.trip_id = t.id AND origin_stop.position = b.origin_position
JOIN cities origin ON origin.id = origin_stop.city_id
JOIN trip_stops destination_stop ON destination_stop.trip_id = t.id AND destination_stop.position = b.destination_position
JOIN cities destination ON destination.id = destination_stop.city_id
WHERE b.passenger_id = ? ORDER BY t.departure_at DESC, b.created_at DESC LIMIT 50
SQL, [$passengerId]);
    }
}
