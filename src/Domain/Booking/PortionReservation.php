<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use DomainException;

final class PortionReservation
{
    /** @param list<SegmentInventory> $segments */
    public function __construct(
        public readonly string $bookingId,
        array $segments,
        public readonly int $quantity,
    ) {
        if ($segments === [] || $quantity < 1) {
            throw new DomainException('A reservation needs a portion and a positive quantity.');
        }
        usort($segments, static fn (SegmentInventory $a, SegmentInventory $b): int => $a->segmentId <=> $b->segmentId);
        foreach ($segments as $segment) {
            $segment->reserve($quantity);
        }
        $this->segments = $segments;
    }

    /** @var list<SegmentInventory> */
    public readonly array $segments;

    public function cancel(): void
    {
        foreach ($this->segments as $segment) {
            $segment->release($this->quantity);
        }
    }
}
