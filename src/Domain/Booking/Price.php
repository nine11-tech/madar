<?php

declare(strict_types=1);

namespace App\Domain\Booking;

final class Price
{
    public function __construct(public readonly int $minorUnits) {}

    /** @param list<int> $segmentPrices */
    public static function forPortion(array $segmentPrices, int $quantity): self
    {
        return new self(array_sum($segmentPrices) * $quantity);
    }
}
