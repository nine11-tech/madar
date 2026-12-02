<?php

declare(strict_types=1);

namespace App\Application\Trip;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;

final class TripSearchService
{
    public function __construct(private readonly Connection $connection) {}

    /** @return list<array<string, mixed>> */
    public function search(string $originSlug, string $destinationSlug, ?string $date = null, int $passengers = 1): array
    {
        $originSlug = strtolower(trim($originSlug));
        $destinationSlug = strtolower(trim($destinationSlug));
        if (!preg_match('/^[a-z0-9-]{2,140}$/', $originSlug) || !preg_match('/^[a-z0-9-]{2,140}$/', $destinationSlug)) {
            throw new InvalidArgumentException('Villes invalides.');
        }
        if ($originSlug === $destinationSlug) {
            throw new InvalidArgumentException('Le départ et la destination doivent être différents.');
        }
        if ($passengers < 1 || $passengers > 8) {
            throw new InvalidArgumentException('Le nombre de passagers doit être compris entre 1 et 8.');
        }

        $parameters = [$originSlug, $destinationSlug];
        $dateClause = '';
        if ($date !== null) {
            $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('Africa/Casablanca'));
            if ($day === false || $day->format('Y-m-d') !== $date) {
                throw new InvalidArgumentException('Date invalide.');
            }
            $parameters[] = $day->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            $parameters[] = $day->modify('+1 day')->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            $dateClause = ' AND os.departure_at >= ? AND os.departure_at < ?';
        } else {
            $parameters[] = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
            $dateClause = ' AND os.departure_at >= ?';
        }
        $parameters[] = $passengers;

        $sql = <<<'SQL'
SELECT t.id, os.departure_at AS departure_at, os.position AS origin_position, ds.position AS destination_position,
       oc.name AS origin_name, dc.name AS destination_name,
       MIN(ts.capacity - COALESCE(active.reserved_quantity, 0)) AS available_seats,
       SUM(ts.price_minor_units) AS price_minor_units
FROM trips t
JOIN trip_stops os ON os.trip_id = t.id
JOIN cities oc ON oc.id = os.city_id
JOIN trip_stops ds ON ds.trip_id = t.id AND ds.position > os.position
JOIN cities dc ON dc.id = ds.city_id
JOIN trip_segments ts ON ts.trip_id = t.id AND ts.sequence_no >= os.position AND ts.sequence_no < ds.position
LEFT JOIN (
    SELECT bs.segment_id, SUM(bs.quantity) AS reserved_quantity
    FROM booking_segments bs
    JOIN bookings b ON b.id = bs.booking_id AND b.status IN ('confirmed', 'completed')
    GROUP BY bs.segment_id
) active ON active.segment_id = ts.id
WHERE t.status = 'scheduled'
  AND t.departure_at > UTC_TIMESTAMP(6)
  AND oc.slug = ?
  AND dc.slug = ?
SQL;
        $sql .= $dateClause;
        $sql .= <<<'SQL'
GROUP BY t.id, os.departure_at, os.position, ds.position, oc.name, dc.name
HAVING MIN(ts.capacity - COALESCE(active.reserved_quantity, 0)) >= ?
ORDER BY os.departure_at ASC
LIMIT 50
SQL;

        return $this->connection->fetchAllAssociative($sql, $parameters);
    }
}
