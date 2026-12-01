<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use DomainException;

final class SegmentInventory
{
    public function __construct(
        public readonly string $segmentId,
        public readonly int $capacity,
        private int $reserved = 0,
    ) {
        if ($capacity < 1 || $reserved < 0 || $reserved > $capacity) {
            throw new DomainException('Invalid segment inventory.');
        }
    }

    public function available(): int
    {
        return $this->capacity - $this->reserved;
    }

    public function reserve(int $quantity): void
    {
        if ($quantity < 1 || $quantity > $this->available()) {
            throw new DomainException('Not enough seats on segment '.$this->segmentId.'.');
        }
        $this->reserved += $quantity;
    }

    public function release(int $quantity): void
    {
        if ($quantity < 1 || $quantity > $this->reserved) {
            throw new DomainException('Invalid release on segment '.$this->segmentId.'.');
        }
        $this->reserved -= $quantity;
    }
}
