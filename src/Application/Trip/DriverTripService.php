<?php

declare(strict_types=1);

namespace App\Application\Trip;

use App\Application\Notification\NotificationService;
use App\Application\Geo\WaypointResolver;
use App\Application\Geo\RouteException;
use App\Shared\IdGenerator;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;

final class DriverTripService
{
    private readonly NotificationService $notifications;

    public function __construct(private readonly Connection $connection, ?NotificationService $notifications = null)
    {
        $this->notifications = $notifications ?? new NotificationService($connection);
    }

    /** @return array{id: string, vehicle_id: string, segment_count: int} */
    public function addVehicle(string $ownerId, string $make, string $model, string $color, int $seatCount): array
    {
        $make = trim($make);
        $model = trim($model);
        $color = trim($color);
        if ($make === '' || mb_strlen($make) > 80 || $model === '' || mb_strlen($model) > 80 || $color === '' || mb_strlen($color) > 40) {
            throw DriverTripException::invalid('Informations véhicule invalides.');
        }
        if ($seatCount < 1 || $seatCount > 8) {
            throw DriverTripException::invalid('Le véhicule doit proposer entre 1 et 8 places.');
        }

        $id = IdGenerator::uuid();
        $this->connection->insert('vehicles', [
            'id' => $id,
            'owner_id' => $ownerId,
            'make' => $make,
            'model' => $model,
            'color' => $color,
            'seat_count' => $seatCount,
            'created_at' => $this->now(),
        ]);

        return ['id' => $id, 'vehicle_id' => $id, 'segment_count' => 0];
    }

    /** @param list<array{city_slug: string, arrival_at: string, departure_at: string, meeting_point_id?: string, geocoded_location?: array{latitude: float, longitude: float, label: string}|null}> $stops */
    /** @param list<int> $segmentPrices */
    public function publish(string $driverId, string $vehicleId, string $departureAt, array $stops, array $segmentPrices): array
    {
        if (count($stops) < 2 || count($stops) > 10 || count($segmentPrices) !== count($stops) - 1) {
            throw DriverTripException::invalid('Un trajet doit contenir au moins deux étapes et un prix par segment.');
        }
        $vehicle = $this->connection->fetchAssociative('SELECT id, seat_count FROM vehicles WHERE id = ? AND owner_id = ?', [$vehicleId, $driverId]);
        if ($vehicle === false) {
            throw DriverTripException::invalid('Véhicule introuvable ou non détenu.');
        }
        $departure = $this->parseDate($departureAt, 'Départ invalide.');
        if ($departure <= new DateTimeImmutable('now', new DateTimeZone('UTC'))) {
            throw DriverTripException::invalid('Le départ doit être dans le futur.');
        }

        $cityIds = [];
        $parsedStops = [];
        $previousDeparture = null;
        foreach ($stops as $index => $stop) {
            try {
                (new WaypointResolver($this->connection))->resolve($stop);
            } catch (RouteException $exception) {
                throw DriverTripException::invalid($exception->getMessage());
            }
            $slug = strtolower(trim($stop['city_slug'] ?? ''));
            $city = $this->connection->fetchAssociative('SELECT id FROM cities WHERE slug = ?', [$slug]);
            if ($city === false || isset($cityIds[$city['id']])) {
                throw DriverTripException::invalid('Étape inconnue ou répétée.');
            }
            $arrival = $this->parseDate($stop['arrival_at'] ?? '', 'Horaire d’arrivée invalide.');
            $stopDeparture = $this->parseDate($stop['departure_at'] ?? '', 'Horaire de départ invalide.');
            if ($stopDeparture < $arrival || ($previousDeparture !== null && $arrival < $previousDeparture) || ($index === 0 && $arrival < $departure)) {
                throw DriverTripException::invalid('Les horaires des étapes doivent être croissants.');
            }
            $cityIds[$city['id']] = true;
            $meetingPointId = null;
            if (($stop['meeting_point_id'] ?? '') !== '') {
                $meetingPoint = $this->connection->fetchAssociative('SELECT id FROM meeting_points WHERE id = ? AND city_id = ?', [(string) $stop['meeting_point_id'], $city['id']]);
                if ($meetingPoint === false) {
                    throw DriverTripException::invalid('Point de rencontre inconnu pour cette ville.');
                }
                $meetingPointId = $meetingPoint['id'];
            }
            $geocoded = $stop['geocoded_location'] ?? null;
            if ($meetingPointId === null && $geocoded !== null) {
                if (!is_array($geocoded) || !isset($geocoded['latitude'], $geocoded['longitude'], $geocoded['label']) || !is_numeric($geocoded['latitude']) || !is_numeric($geocoded['longitude']) || !is_string($geocoded['label']) || mb_strlen($geocoded['label']) > 255 || (float) $geocoded['latitude'] < 20 || (float) $geocoded['latitude'] > 36.5 || (float) $geocoded['longitude'] < -18.5 || (float) $geocoded['longitude'] > -0.5) {
                    throw DriverTripException::invalid('Lieu géographique invalide.');
                }
                $geocoded = ['latitude' => (float) $geocoded['latitude'], 'longitude' => (float) $geocoded['longitude'], 'label' => trim($geocoded['label'])];
            }
            $parsedStops[] = ['city_id' => $city['id'], 'meeting_point_id' => $meetingPointId, 'geocoded' => $geocoded, 'arrival' => $arrival, 'departure' => $stopDeparture];
            $previousDeparture = $stopDeparture;
        }
        foreach ($segmentPrices as $price) {
            if ($price < 0 || $price > 1000000) {
                throw DriverTripException::invalid('Prix de segment invalide.');
            }
        }

        return $this->connection->transactional(function () use ($driverId, $vehicleId, $vehicle, $departure, $parsedStops, $segmentPrices): array {
            $tripId = IdGenerator::uuid();
            $now = $this->now();
            $this->connection->insert('trips', [
                'id' => $tripId,
                'driver_id' => $driverId,
                'vehicle_id' => $vehicleId,
                'status' => 'scheduled',
                'departure_at' => $departure->format('Y-m-d H:i:s.u'),
                'created_at' => $now,
            ]);
            $stopIds = [];
            foreach ($parsedStops as $position => $stop) {
                $stopId = IdGenerator::uuid();
                $stopIds[] = $stopId;
                $meetingPointId = $stop['meeting_point_id'];
                if ($meetingPointId === null && $stop['geocoded'] !== null) {
                    $meetingPointId = IdGenerator::uuid();
                    $this->connection->insert('meeting_points', [
                        'id' => $meetingPointId,
                        'city_id' => $stop['city_id'],
                        'label' => 'Lieu sélectionné',
                        'address' => $stop['geocoded']['label'],
                        'latitude' => $stop['geocoded']['latitude'],
                        'longitude' => $stop['geocoded']['longitude'],
                        'created_at' => $now,
                    ]);
                }
                $this->connection->insert('trip_stops', [
                    'id' => $stopId,
                    'trip_id' => $tripId,
                    'city_id' => $stop['city_id'],
                    'meeting_point_id' => $meetingPointId,
                    'position' => $position,
                    'arrival_at' => $stop['arrival']->format('Y-m-d H:i:s.u'),
                    'departure_at' => $stop['departure']->format('Y-m-d H:i:s.u'),
                ]);
            }
            foreach ($segmentPrices as $sequence => $price) {
                $this->connection->insert('trip_segments', [
                    'id' => IdGenerator::uuid(),
                    'trip_id' => $tripId,
                    'origin_stop_id' => $stopIds[$sequence],
                    'destination_stop_id' => $stopIds[$sequence + 1],
                    'sequence_no' => $sequence,
                    'capacity' => $vehicle['seat_count'],
                    'price_minor_units' => $price,
                ]);
            }

            return ['id' => $tripId, 'vehicle_id' => $vehicleId, 'segment_count' => count($segmentPrices)];
        });
    }

    /** @return array{trip_id: string, cancelled_bookings: int, refunded_minor_units: int} */
    public function cancel(string $driverId, string $tripId): array
    {
        return $this->connection->transactional(function () use ($driverId, $tripId): array {
            $trip = $this->connection->fetchAssociative('SELECT id, driver_id, status FROM trips WHERE id = ? FOR UPDATE', [$tripId]);
            if ($trip === false || $trip['driver_id'] !== $driverId) {
                throw DriverTripException::invalid('Trajet introuvable ou non détenu.');
            }
            if ($trip['status'] === 'cancelled') {
                return ['trip_id' => $tripId, 'cancelled_bookings' => 0, 'refunded_minor_units' => 0];
            }
            if ($trip['status'] !== 'scheduled') {
                throw DriverTripException::invalid('Ce trajet ne peut plus être annulé.');
            }

            $refunded = (int) $this->connection->fetchOne("SELECT COALESCE(SUM(total_minor_units), 0) FROM bookings WHERE trip_id = ? AND status = 'confirmed'", [$tripId]);
            $cancelled = (int) $this->connection->fetchOne("SELECT COUNT(*) FROM bookings WHERE trip_id = ? AND status = 'confirmed'", [$tripId]);
            $passengerIds = $this->connection->fetchFirstColumn("SELECT DISTINCT passenger_id FROM bookings WHERE trip_id = ? AND status = 'confirmed'", [$tripId]);
            $this->connection->executeStatement("UPDATE bookings SET status = 'cancelled', cancelled_at = UTC_TIMESTAMP(6) WHERE trip_id = ? AND status = 'confirmed'", [$tripId]);
            $this->connection->executeStatement("UPDATE simulated_payments p JOIN bookings b ON b.id = p.booking_id SET p.status = 'refunded' WHERE b.trip_id = ? AND b.status = 'cancelled' AND p.status = 'succeeded'", [$tripId]);
            $this->connection->executeStatement("UPDATE trips SET status = 'cancelled' WHERE id = ?", [$tripId]);
            foreach ($passengerIds as $passengerId) {
                $this->notifications->create(
                    (string) $passengerId,
                    'trip.cancelled',
                    'Trajet annulé',
                    'Le trajet MADAR a été annulé. Votre réservation a été remboursée.'
                );
            }

            return ['trip_id' => $tripId, 'cancelled_bookings' => $cancelled, 'refunded_minor_units' => $refunded];
        });
    }

    /** @return array{trip_id: string, completed_bookings: int} */
    public function complete(string $driverId, string $tripId): array
    {
        return $this->connection->transactional(function () use ($driverId, $tripId): array {
            $trip = $this->connection->fetchAssociative(<<<'SQL'
SELECT id, driver_id, status, departure_at,
       (SELECT arrival_at FROM trip_stops WHERE trip_id = trips.id ORDER BY position DESC LIMIT 1) AS final_arrival_at
FROM trips WHERE id = ? FOR UPDATE
SQL, [$tripId]);
            if ($trip === false || $trip['driver_id'] !== $driverId) {
                throw DriverTripException::invalid('Trajet introuvable ou non détenu.');
            }
            if ($trip['status'] === 'completed') {
                return ['trip_id' => $tripId, 'completed_bookings' => 0];
            }
            $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            if ($trip['status'] !== 'scheduled' || $trip['final_arrival_at'] === null || new DateTimeImmutable((string) $trip['final_arrival_at'], new DateTimeZone('UTC')) > $now) {
                throw DriverTripException::invalid('Le trajet ne peut pas encore être clôturé.');
            }
            $completed = (int) $this->connection->fetchOne("SELECT COUNT(*) FROM bookings WHERE trip_id = ? AND status = 'confirmed'", [$tripId]);
            $this->connection->executeStatement("UPDATE bookings SET status = 'completed' WHERE trip_id = ? AND status = 'confirmed'", [$tripId]);
            $this->connection->executeStatement("UPDATE trips SET status = 'completed' WHERE id = ?", [$tripId]);

            return ['trip_id' => $tripId, 'completed_bookings' => $completed];
        });
    }

    /** @return array{trip_id: string, segments: list<array<string, mixed>>, stops: list<array<string, mixed>>} */
    public function manifest(string $driverId, string $tripId): array
    {
        $trip = $this->connection->fetchAssociative('SELECT id FROM trips WHERE id = ? AND driver_id = ?', [$tripId, $driverId]);
        if ($trip === false) {
            throw DriverTripException::invalid('Trajet introuvable ou non détenu.');
        }

        $segments = $this->connection->fetchAllAssociative(<<<'SQL'
SELECT ts.sequence_no, ts.capacity,
       COALESCE(SUM(CASE WHEN b.status IN ('confirmed', 'completed') THEN bs.quantity ELSE 0 END), 0) AS reserved_quantity
FROM trip_segments ts
LEFT JOIN booking_segments bs ON bs.segment_id = ts.id
LEFT JOIN bookings b ON b.id = bs.booking_id
WHERE ts.trip_id = ? GROUP BY ts.id, ts.sequence_no, ts.capacity ORDER BY ts.sequence_no
SQL, [$tripId]);
        foreach ($segments as &$segment) {
            $segment['available_seats'] = (int) $segment['capacity'] - (int) $segment['reserved_quantity'];
            $segment['reserved_quantity'] = (int) $segment['reserved_quantity'];
            $segment['capacity'] = (int) $segment['capacity'];
        }
        unset($segment);

        $stops = $this->connection->fetchAllAssociative(<<<'SQL'
SELECT s.position, c.name,
       COALESCE((SELECT SUM(b.quantity) FROM bookings b WHERE b.trip_id = s.trip_id AND b.origin_position = s.position AND b.status IN ('confirmed', 'completed')), 0) AS boarding_quantity,
       COALESCE((SELECT SUM(b.quantity) FROM bookings b WHERE b.trip_id = s.trip_id AND b.destination_position = s.position AND b.status IN ('confirmed', 'completed')), 0) AS alighting_quantity,
       (SELECT JSON_ARRAYAGG(JSON_OBJECT('booking_id', b.id, 'passenger', CONCAT(LEFT(u.display_name, 1), '.'), 'quantity', b.quantity))
        FROM bookings b JOIN users u ON u.id = b.passenger_id
        WHERE b.trip_id = s.trip_id AND b.origin_position = s.position AND b.status IN ('confirmed', 'completed')) AS boarding_manifest
FROM trip_stops s JOIN cities c ON c.id = s.city_id
WHERE s.trip_id = ? ORDER BY s.position
SQL, [$tripId]);
        foreach ($stops as &$stop) {
            $stop['boarding_quantity'] = (int) $stop['boarding_quantity'];
            $stop['alighting_quantity'] = (int) $stop['alighting_quantity'];
            $stop['boarding_manifest'] = $stop['boarding_manifest'] === null ? [] : json_decode((string) $stop['boarding_manifest'], true, 512, JSON_THROW_ON_ERROR);
        }
        unset($stop);

        return ['trip_id' => $tripId, 'segments' => $segments, 'stops' => $stops];
    }

    private function parseDate(string $value, string $message): DateTimeImmutable
    {
        try {
            $date = new DateTimeImmutable($value, new DateTimeZone('UTC'));
        } catch (\Exception) {
            throw DriverTripException::invalid($message);
        }
        if ((int) $date->format('Y') < 2026) {
            throw DriverTripException::invalid($message);
        }

        return $date->setTimezone(new DateTimeZone('UTC'));
    }

    private function now(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
    }
}
