<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class DemoSeedTest extends KernelTestCase
{
    public function testRerunPreservesCancelledTripAndContractualData(): void
    {
        self::bootKernel(['environment' => 'demo']);
        $connection = self::$kernel->getContainer()->get('doctrine')->getConnection();
        self::assertInstanceOf(Connection::class, $connection);
        foreach (['notifications', 'audit_events', 'reviews', 'idempotency_records', 'simulated_payments', 'booking_segments', 'trip_segments', 'trip_stops', 'bookings', 'trips', 'vehicles', 'meeting_points', 'cities', 'users'] as $table) {
            $connection->executeStatement('DELETE FROM '.$table);
        }
        $application = new Application(self::$kernel);
        $application->setAutoExit(false);
        $command = new CommandTester($application->find('app:demo:seed'));
        self::assertSame(0, $command->execute([]));
        $tripId = '00000000-0000-4000-8000-000000000004';
        $bookingCount = (int) $connection->fetchOne('SELECT COUNT(*) FROM bookings WHERE trip_id = ?', [$tripId]);
        $connection->executeStatement('UPDATE trips SET status = ? WHERE id = ?', ['cancelled', $tripId]);
        $connection->executeStatement('UPDATE trip_segments SET price_minor_units = ? WHERE trip_id = ? AND sequence_no = 0', [9876, $tripId]);
        $before = $connection->fetchOne('SELECT departure_at FROM trips WHERE id = ?', [$tripId]);

        self::assertSame(0, $command->execute([]));
        self::assertSame('cancelled', $connection->fetchOne('SELECT status FROM trips WHERE id = ?', [$tripId]));
        self::assertSame($before, $connection->fetchOne('SELECT departure_at FROM trips WHERE id = ?', [$tripId]));
        self::assertSame(9876, (int) $connection->fetchOne('SELECT price_minor_units FROM trip_segments WHERE trip_id = ? AND sequence_no = 0', [$tripId]));
        self::assertSame($bookingCount, (int) $connection->fetchOne('SELECT COUNT(*) FROM bookings WHERE trip_id = ?', [$tripId]));
    }
}
