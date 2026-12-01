<?php

declare(strict_types=1);

namespace App\Application\Booking;

final readonly class CancellationReceipt
{
    public function __construct(
        public string $bookingId,
        public int $refundedMinorUnits,
        public bool $alreadyCancelled = false,
    ) {}
}
