<?php

declare(strict_types=1);

namespace App\Tests\Unit\Booking;

use App\Domain\Booking\PortionReservation;
use App\Domain\Booking\SegmentInventory;
use DomainException;
use PHPUnit\Framework\TestCase;

final class SegmentInventoryTest extends TestCase
{
    public function testNonOverlappingReservationsReuseCapacity(): void
    {
        $agadirEssaouira = new SegmentInventory('a-e', 1);
        $essaouiraMarrakech = new SegmentInventory('e-m', 1);
        $marrakechCasa = new SegmentInventory('m-c', 1);

        new PortionReservation('first', [$agadirEssaouira, $essaouiraMarrakech], 1);
        new PortionReservation('second', [$marrakechCasa], 1);

        self::assertSame(0, $agadirEssaouira->available());
        self::assertSame(0, $essaouiraMarrakech->available());
        self::assertSame(0, $marrakechCasa->available());
    }

    public function testOverlappingReservationCannotOverbook(): void
    {
        $segment = new SegmentInventory('shared', 1);
        new PortionReservation('first', [$segment], 1);

        $this->expectException(DomainException::class);
        new PortionReservation('second', [$segment], 1);
    }

    public function testCancellationReleasesExactlyItsSegments(): void
    {
        $first = new SegmentInventory('first', 2);
        $second = new SegmentInventory('second', 2);
        $reservation = new PortionReservation('booking', [$first, $second], 1);

        $reservation->cancel();

        self::assertSame(2, $first->available());
        self::assertSame(2, $second->available());
    }

    public function testPriceUsesExactMinorUnits(): void
    {
        self::assertSame(12500, \App\Domain\Booking\Price::forPortion([3500, 2750], 2)->minorUnits);
    }
}
