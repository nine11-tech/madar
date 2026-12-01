<?php

declare(strict_types=1);

namespace App\Application\Booking;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;

final class BookingService
{
    private const OPERATION = 'booking.create';

    public function __construct(private readonly Connection $connection) {}

    public function book(
        string $passengerId,
        string $tripId,
        int $originPosition,
        int $destinationPosition,
        int $quantity,
        string $idempotencyKey,
    ): BookingReceipt {
        if ($quantity < 1 || $quantity > 8) {
            throw BookingException::invalid('La réservation doit contenir entre 1 et 8 places.');
        }
        if ($destinationPosition <= $originPosition) {
            throw BookingException::invalid('La destination doit suivre le départ.');
        }
        if (!preg_match('/^[A-Za-z0-9._:-]{8,120}$/', $idempotencyKey)) {
            throw BookingException::invalid('Clé d’idempotence invalide.');
        }

        $requestHash = hash('sha256', json_encode([
            $tripId, $originPosition, $destinationPosition, $quantity,
        ], JSON_THROW_ON_ERROR));

        return $this->connection->transactional(function () use (
            $passengerId,
            $tripId,
            $originPosition,
            $destinationPosition,
            $quantity,
            $idempotencyKey,
            $requestHash,
        ): BookingReceipt {
            $trip = $this->connection->fetchAssociative(
                'SELECT id, driver_id, status, departure_at FROM trips WHERE id = ? FOR UPDATE',
                [$tripId],
            );
            if ($trip === false) {
                throw BookingException::invalid('Trajet introuvable.');
            }
            if ($trip['driver_id'] === $passengerId) {
                throw BookingException::invalid('Le conducteur ne peut pas réserver son propre trajet.');
            }
            if ($trip['status'] !== 'scheduled' || new DateTimeImmutable((string) $trip['departure_at'], new DateTimeZone('UTC')) <= new DateTimeImmutable('now', new DateTimeZone('UTC'))) {
                throw BookingException::invalid('Ce trajet n’accepte plus de réservation.');
            }

            // INSERT IGNORE creates or obtains the per-user operation row; the following
            // SELECT locks it so retries serialize without creating duplicate payments.
            $this->connection->executeStatement(
                'INSERT INTO idempotency_records (id, user_id, operation, idempotency_key, request_hash, created_at) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(6)) ON DUPLICATE KEY UPDATE id = id',
                [$this->newId(), $passengerId, self::OPERATION, $idempotencyKey, $requestHash],
            );
            $idempotency = $this->connection->fetchAssociative(
                'SELECT request_hash, response_booking_id FROM idempotency_records WHERE user_id = ? AND operation = ? AND idempotency_key = ? FOR UPDATE',
                [$passengerId, self::OPERATION, $idempotencyKey],
            );
            if ($idempotency['request_hash'] !== $requestHash) {
                throw BookingException::invalid('Cette clé d’idempotence est déjà utilisée pour une autre demande.');
            }
            if ($idempotency['response_booking_id'] !== null) {
                return $this->receiptFor((string) $idempotency['response_booking_id']);
            }

            $segments = $this->connection->fetchAllAssociative(<<<'SQL'
SELECT ts.id, ts.sequence_no, ts.price_minor_units, ts.capacity,
       COALESCE(SUM(CASE WHEN b.status IN ('confirmed', 'completed') THEN bs.quantity ELSE 0 END), 0) AS reserved_quantity
FROM trip_segments ts
LEFT JOIN booking_segments bs ON bs.segment_id = ts.id
LEFT JOIN bookings b ON b.id = bs.booking_id
WHERE ts.trip_id = ? AND ts.sequence_no >= ? AND ts.sequence_no < ?
GROUP BY ts.id, ts.sequence_no, ts.price_minor_units, ts.capacity
ORDER BY ts.sequence_no
FOR UPDATE
SQL, [$tripId, $originPosition, $destinationPosition]);
            if (count($segments) !== $destinationPosition - $originPosition) {
                throw BookingException::invalid('Portion de trajet invalide.');
            }

            $total = 0;
            foreach ($segments as $segment) {
                if ((int) $segment['capacity'] - (int) $segment['reserved_quantity'] < $quantity) {
                    throw BookingException::invalid('Il ne reste pas assez de places sur toute la portion.');
                }
                $total += (int) $segment['price_minor_units'] * $quantity;
            }

            $bookingId = $this->newId();
            $now = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
            $this->connection->insert('bookings', [
                'id' => $bookingId,
                'trip_id' => $tripId,
                'passenger_id' => $passengerId,
                'origin_position' => $originPosition,
                'destination_position' => $destinationPosition,
                'quantity' => $quantity,
                'total_minor_units' => $total,
                'status' => 'confirmed',
                'created_at' => $now,
            ]);
            foreach ($segments as $segment) {
                $this->connection->insert('booking_segments', [
                    'booking_id' => $bookingId,
                    'segment_id' => $segment['id'],
                    'quantity' => $quantity,
                ]);
            }
            $this->connection->insert('simulated_payments', [
                'id' => $this->newId(),
                'booking_id' => $bookingId,
                'amount_minor_units' => $total,
                'status' => 'succeeded',
                'created_at' => $now,
            ]);
            $this->connection->executeStatement(
                'UPDATE idempotency_records SET response_booking_id = ? WHERE user_id = ? AND operation = ? AND idempotency_key = ?',
                [$bookingId, $passengerId, self::OPERATION, $idempotencyKey],
            );

            return new BookingReceipt($bookingId, $total, $quantity, array_values(array_map('strval', array_column($segments, 'id'))));
        });
    }

    public function cancel(string $passengerId, string $bookingId): CancellationReceipt
    {
        return $this->connection->transactional(function () use ($passengerId, $bookingId): CancellationReceipt {
            $booking = $this->connection->fetchAssociative(
                'SELECT id, trip_id, passenger_id, total_minor_units, status FROM bookings WHERE id = ? FOR UPDATE',
                [$bookingId],
            );
            if ($booking === false || $booking['passenger_id'] !== $passengerId) {
                throw BookingException::invalid('Réservation introuvable ou accès non autorisé.');
            }
            if ($booking['status'] === 'cancelled') {
                return new CancellationReceipt($bookingId, (int) $booking['total_minor_units'], true);
            }
            if ($booking['status'] !== 'confirmed') {
                throw BookingException::invalid('Cette réservation ne peut plus être annulée.');
            }

            $trip = $this->connection->fetchAssociative(
                'SELECT departure_at FROM trips WHERE id = ? FOR UPDATE',
                [$booking['trip_id']],
            );
            if ($trip === false || new DateTimeImmutable((string) $trip['departure_at'], new DateTimeZone('UTC')) <= new DateTimeImmutable('now', new DateTimeZone('UTC'))) {
                throw BookingException::invalid('Le départ est passé ; la réservation ne peut plus être annulée.');
            }

            $this->connection->executeStatement(
                'UPDATE bookings SET status = ?, cancelled_at = UTC_TIMESTAMP(6) WHERE id = ?',
                ['cancelled', $bookingId],
            );
            $this->connection->executeStatement(
                'UPDATE simulated_payments SET status = ? WHERE booking_id = ? AND status = ?',
                ['refunded', $bookingId, 'succeeded'],
            );

            return new CancellationReceipt($bookingId, (int) $booking['total_minor_units']);
        });
    }

    private function receiptFor(string $bookingId): BookingReceipt
    {
        $booking = $this->connection->fetchAssociative('SELECT id, total_minor_units, quantity FROM bookings WHERE id = ?', [$bookingId]);
        if ($booking === false) {
            throw BookingException::invalid('Réservation idempotente incohérente.');
        }
        $segments = $this->connection->fetchFirstColumn('SELECT segment_id FROM booking_segments WHERE booking_id = ? ORDER BY segment_id', [$bookingId]);

        return new BookingReceipt((string) $booking['id'], (int) $booking['total_minor_units'], (int) $booking['quantity'], array_values(array_map('strval', $segments)));
    }

    private function newId(): string
    {
        $hex = bin2hex(random_bytes(16));

        return sprintf('%s-%s-4%s-%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 13, 3), substr($hex, 16, 4), substr($hex, 20));
    }
}
