<?php

declare(strict_types=1);

namespace App\Application\Booking;

final readonly class BookingReceipt
{
    /** @param list<string> $segmentIds */
    public function __construct(
        public string $bookingId,
        public int $totalMinorUnits,
        public int $quantity,
        public array $segmentIds,
        public bool $replayed = false,
        public string $status = 'confirmed',
    ) {}
}
