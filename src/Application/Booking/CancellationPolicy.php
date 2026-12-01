<?php

declare(strict_types=1);

namespace App\Application\Booking;

use DateTimeImmutable;

final class CancellationPolicy
{
    /** @return array{refund_minor_units: int, policy: string, consequence: string} */
    public function passenger(int $totalMinorUnits, DateTimeImmutable $departureAt, DateTimeImmutable $now): array
    {
        if ($departureAt <= $now) {
            throw BookingException::invalid('Le départ est passé ; la réservation ne peut plus être annulée.');
        }

        return [
            'refund_minor_units' => $totalMinorUnits,
            'policy' => 'passenger_full_refund_before_departure',
            'consequence' => 'Annulation immédiate, libération des segments réservés et remboursement simulé intégral.',
        ];
    }

    /** @return array{refund_minor_units: int, policy: string, consequence: string} */
    public function driver(int $totalMinorUnits): array
    {
        return [
            'refund_minor_units' => $totalMinorUnits,
            'policy' => 'driver_full_refund_on_trip_cancellation',
            'consequence' => 'Annulation du trajet, annulation de toutes les réservations confirmées et remboursement simulé intégral.',
        ];
    }
}
