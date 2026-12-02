<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Application\Booking\BookingException;
use App\Application\Booking\CancellationPolicy;
use App\Application\Booking\BookingService;
use App\Application\Trip\DriverTripService;
use App\Application\Geo\WaypointResolver;
use App\Application\Geo\RouteException;
use App\Application\Geo\RoutePlanner;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use App\Application\Trip\DriverAnalyticsService;
use App\Application\Review\ReviewException;
use App\Application\Review\ReviewService;
use App\Application\Profile\PublicDriverProfileService;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class BookingServiceTest extends KernelTestCase
{
    private Connection $db;
    private BookingService $bookings;

    protected function setUp(): void
    {
        self::bootKernel(['environment' => 'test']);
        $this->db = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->bookings = new BookingService($this->db, new CancellationPolicy());

        foreach (['notifications', 'audit_events', 'reviews', 'idempotency_records', 'simulated_payments', 'booking_segments', 'trip_segments', 'trip_stops', 'bookings', 'trips', 'vehicles', 'meeting_points', 'cities', 'users'] as $table) {
            $this->db->executeStatement('DELETE FROM '.$table);
        }
        $now = $this->now();
        $future = (new DateTimeImmutable('+1 day', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
        foreach ([['driver', 'driver@test.local'], ['passenger', 'passenger@test.local'], ['passenger-2', 'passenger2@test.local']] as $user) {
            $this->db->insert('users', [
                'id' => $user[0], 'email' => $user[1], 'display_name' => $user[0],
                'password_hash' => 'test', 'roles' => '["ROLE_USER"]', 'created_at' => $now,
            ]);
        }
        foreach ([['city-a', 'Agadir'], ['city-b', 'Essaouira'], ['city-c', 'Marrakech'], ['city-d', 'Casablanca']] as $city) {
            $this->db->insert('cities', [
                'id' => $city[0], 'name' => $city[1], 'slug' => strtolower($city[1]), 'latitude' => 30, 'longitude' => -9,
            ]);
        }
        $this->db->insert('trips', [
            'id' => 'trip-1', 'driver_id' => 'driver', 'status' => 'scheduled', 'departure_at' => $future, 'created_at' => $now,
        ]);
        foreach ([['stop-a', 'city-a', 0], ['stop-b', 'city-b', 1], ['stop-c', 'city-c', 2], ['stop-d', 'city-d', 3]] as $stop) {
            $this->db->insert('trip_stops', [
                'id' => $stop[0], 'trip_id' => 'trip-1', 'city_id' => $stop[1], 'position' => $stop[2],
                'arrival_at' => $future, 'departure_at' => $future,
            ]);
        }
        foreach ([['segment-a', 'stop-a', 'stop-b', 0, 3500], ['segment-b', 'stop-b', 'stop-c', 1, 4500], ['segment-c', 'stop-c', 'stop-d', 2, 5500]] as $segment) {
            $this->db->insert('trip_segments', [
                'id' => $segment[0], 'trip_id' => 'trip-1', 'origin_stop_id' => $segment[1], 'destination_stop_id' => $segment[2],
                'sequence_no' => $segment[3], 'capacity' => 1, 'price_minor_units' => $segment[4],
            ]);
        }
    }

    public function testPortionsReuseCapacityAndRetriesAreIdempotent(): void
    {
        $first = $this->bookings->book('passenger', 'trip-1', 1, 3, 1, 'portion-booking-1');
        $second = $this->bookings->book('passenger-2', 'trip-1', 0, 1, 1, 'portion-booking-2');
        $retry = $this->bookings->book('passenger', 'trip-1', 1, 3, 1, 'portion-booking-1');

        self::assertSame(10000, $first->totalMinorUnits);
        self::assertFalse($first->replayed);
        self::assertSame(3500, $second->totalMinorUnits);
        self::assertSame($first->bookingId, $retry->bookingId);
        self::assertTrue($retry->replayed);
        self::assertSame(2, (int) $this->db->fetchOne('SELECT COUNT(*) FROM simulated_payments'));
        self::assertSame(3, (int) $this->db->fetchOne('SELECT COUNT(*) FROM booking_segments'));
        $analytics = (new DriverAnalyticsService($this->db))->forDriver('driver');
        self::assertSame(2, $analytics['confirmed_bookings']);
        self::assertSame(3, $analytics['seats_sold']);
        self::assertSame(13500, $analytics['revenue_minor_units']);
    }

    public function testOverlappingFinalSeatIsRejectedAndDriverCannotBook(): void
    {
        $this->bookings->book('passenger', 'trip-1', 0, 2, 1, 'overlap-booking-1');

        $this->expectException(BookingException::class);
        $this->bookings->book('passenger-2', 'trip-1', 1, 3, 1, 'overlap-booking-2');
    }

    public function testReplayPreservesOriginalBookingAcrossCancellationAndDeparture(): void
    {
        $created = $this->bookings->book('passenger', 'trip-1', 0, 1, 1, 'replay-cancelled-1');
        $this->bookings->cancel('passenger', $created->bookingId);
        $this->db->executeStatement('UPDATE trips SET status = ?, departure_at = UTC_TIMESTAMP(6) WHERE id = ?', ['cancelled', 'trip-1']);

        $replayed = $this->bookings->book('passenger', 'trip-1', 0, 1, 1, 'replay-cancelled-1');
        self::assertSame($created->bookingId, $replayed->bookingId);
        self::assertTrue($replayed->replayed);
        self::assertSame('cancelled', $replayed->status);
        self::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM simulated_payments'));
        self::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM booking_segments'));
        self::assertSame(1, (int) $this->db->fetchOne("SELECT COUNT(*) FROM notifications WHERE type = 'booking.confirmed'"));

        $this->expectException(BookingException::class);
        $this->bookings->book('passenger', 'trip-1', 0, 2, 1, 'replay-cancelled-1');
    }

    public function testWaypointResolutionUsesMeetingPointAndRejectsWrongCity(): void
    {
        $this->db->executeStatement('UPDATE cities SET latitude = 30.42, longitude = -9.59 WHERE id = ?', ['city-a']);
        $this->db->insert('meeting_points', ['id' => 'point-a', 'city_id' => 'city-a', 'label' => 'Gare', 'address' => 'Gare', 'latitude' => 30.43, 'longitude' => -9.58, 'created_at' => $this->now()]);
        $resolver = new WaypointResolver($this->db);
        self::assertSame(['latitude' => 30.42, 'longitude' => -9.59], $resolver->resolve(['city_slug' => 'agadir']));
        self::assertSame(['latitude' => 30.43, 'longitude' => -9.58], $resolver->resolve(['city_slug' => 'agadir', 'meeting_point_id' => 'point-a']));
        self::assertSame(['latitude' => 30.44, 'longitude' => -9.57], $resolver->resolve(['city_slug' => 'agadir', 'geocoded_location' => ['latitude' => 30.44, 'longitude' => -9.57, 'label' => 'Place publique']]));
        $this->db->executeStatement('UPDATE trip_stops SET meeting_point_id = ? WHERE id = ?', ['point-a', 'stop-a']);
        self::assertSame(['latitude' => 30.43, 'longitude' => -9.58], $resolver->forTrip('trip-1')[0]);

        $this->expectException(RouteException::class);
        $resolver->resolve(['city_slug' => 'essaouira', 'meeting_point_id' => 'point-a']);
    }

    public function testPersistedWaypointsReachOsrmInStopOrder(): void
    {
        $this->db->executeStatement('UPDATE cities SET latitude = 30.42, longitude = -9.59 WHERE id = ?', ['city-a']);
        $this->db->executeStatement('UPDATE cities SET latitude = 31.51, longitude = -9.77 WHERE id = ?', ['city-b']);
        $this->db->executeStatement('UPDATE cities SET latitude = 31.63, longitude = -7.98 WHERE id = ?', ['city-c']);
        $this->db->executeStatement('UPDATE cities SET latitude = 33.57, longitude = -7.59 WHERE id = ?', ['city-d']);
        $this->db->insert('meeting_points', ['id' => 'point-b', 'city_id' => 'city-b', 'label' => 'Port', 'address' => 'Port', 'latitude' => 31.52, 'longitude' => -9.76, 'created_at' => $this->now()]);
        $this->db->executeStatement('UPDATE trip_stops SET meeting_point_id = ? WHERE id = ?', ['point-b', 'stop-b']);
        $http = new MockHttpClient(static function (string $method, string $url): MockResponse {
            self::assertSame('GET', $method);
            self::assertStringContainsString('-9.590000,30.420000;-9.760000,31.520000;-7.980000,31.630000;-7.590000,33.570000', $url);
            return new MockResponse(json_encode(['code' => 'Ok', 'routes' => [['distance' => 1000, 'duration' => 60, 'geometry' => ['coordinates' => [[-9.59, 30.42], [-7.59, 33.57]]], 'legs' => array_fill(0, 3, ['distance' => 1000, 'duration' => 60])]]], JSON_THROW_ON_ERROR));
        });
        $route = (new RoutePlanner($http, new ArrayAdapter(), 'https://nominatim.invalid', 'https://osrm.invalid'))->route((new WaypointResolver($this->db))->forTrip('trip-1'));
        self::assertCount(3, $route['legs']);
    }

    public function testDriverCannotBookOwnTrip(): void
    {
        $this->expectException(BookingException::class);
        $this->bookings->book('driver', 'trip-1', 0, 1, 1, 'driver-booking-1');
    }

    public function testCancellationReleasesOnlyItsAllocationAndRefundsOnce(): void
    {
        $booking = $this->bookings->book('passenger', 'trip-1', 1, 3, 1, 'cancel-booking-1');

        self::assertSame($booking->totalMinorUnits, $this->bookings->cancellationPreview('passenger', $booking->bookingId)['refund_minor_units']);

        $cancelled = $this->bookings->cancel('passenger', $booking->bookingId);
        $repeated = $this->bookings->cancel('passenger', $booking->bookingId);
        $replacement = $this->bookings->book('passenger-2', 'trip-1', 1, 3, 1, 'cancel-booking-2');

        self::assertSame($booking->totalMinorUnits, $cancelled->refundedMinorUnits);
        self::assertTrue($repeated->alreadyCancelled);
        self::assertSame($booking->totalMinorUnits, $replacement->totalMinorUnits);
        self::assertSame('cancelled', $this->db->fetchOne('SELECT status FROM bookings WHERE id = ?', [$booking->bookingId]));
        self::assertSame('refunded', $this->db->fetchOne('SELECT status FROM simulated_payments WHERE booking_id = ?', [$booking->bookingId]));
        self::assertSame('scheduled', $this->db->fetchOne('SELECT status FROM trips WHERE id = ?', ['trip-1']));
        self::assertSame(1, (int) $this->db->fetchOne("SELECT COUNT(*) FROM bookings WHERE status = 'cancelled'"));
    }

    public function testPassengerCannotCancelAnotherPassengerBooking(): void
    {
        $booking = $this->bookings->book('passenger', 'trip-1', 0, 1, 1, 'owner-booking-1');

        $this->expectException(BookingException::class);
        $this->bookings->cancel('passenger-2', $booking->bookingId);
    }

    public function testDriverCancellationRefundsAllConfirmedBookingsAtomically(): void
    {
        $booking = $this->bookings->book('passenger', 'trip-1', 0, 1, 1, 'driver-cancel-booking-1');
        $secondBooking = $this->bookings->book('passenger-2', 'trip-1', 1, 2, 1, 'driver-cancel-booking-2');
        $result = (new DriverTripService($this->db))->cancel('driver', 'trip-1');

        self::assertSame(2, $result['cancelled_bookings']);
        self::assertSame($booking->totalMinorUnits + $secondBooking->totalMinorUnits, $result['refunded_minor_units']);
        self::assertSame('cancelled', $this->db->fetchOne('SELECT status FROM trips WHERE id = ?', ['trip-1']));
        self::assertSame('refunded', $this->db->fetchOne('SELECT status FROM simulated_payments WHERE booking_id = ?', [$booking->bookingId]));
        self::assertSame('refunded', $this->db->fetchOne('SELECT status FROM simulated_payments WHERE booking_id = ?', [$secondBooking->bookingId]));
        self::assertSame(1, (int) $this->db->fetchOne("SELECT COUNT(*) FROM notifications WHERE user_id = 'passenger' AND type = 'trip.cancelled'"));
        self::assertSame(1, (int) $this->db->fetchOne("SELECT COUNT(*) FROM notifications WHERE user_id = 'passenger-2' AND type = 'trip.cancelled'"));
        self::assertSame(2, (int) $this->db->fetchOne("SELECT COUNT(*) FROM notifications WHERE type = 'trip.cancelled'"));
        self::assertStringNotContainsString('passenger', (string) $this->db->fetchOne("SELECT body FROM notifications WHERE type = 'trip.cancelled' LIMIT 1"));
        self::assertSame(0, (new DriverTripService($this->db))->cancel('driver', 'trip-1')['cancelled_bookings']);
        self::assertSame(2, (int) $this->db->fetchOne("SELECT COUNT(*) FROM notifications WHERE type = 'trip.cancelled'"));
    }

    public function testOnlyParticipantsCanReviewOnceAfterCompletion(): void
    {
        $booking = $this->bookings->book('passenger', 'trip-1', 0, 2, 1, 'review-booking-1');
        $past = (new DateTimeImmutable('-1 hour', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
        $this->db->executeStatement('UPDATE trips SET departure_at = ? WHERE id = ?', [$past, 'trip-1']);
        $this->db->executeStatement('UPDATE trip_stops SET arrival_at = ?, departure_at = ? WHERE trip_id = ?', [$past, $past, 'trip-1']);
        (new DriverTripService($this->db))->complete('driver', 'trip-1');
        $reviews = new ReviewService($this->db);

        $passengerReview = $reviews->create('passenger', 'trip-1', 'driver', 5, 'Trajet ponctuel.');
        $driverReview = $reviews->create('driver', 'trip-1', 'passenger', 4, 'Passager agréable.');

        self::assertSame(5, $passengerReview['rating']);
        self::assertSame(4, $driverReview['rating']);
        self::assertSame(2, (int) $this->db->fetchOne('SELECT COUNT(*) FROM reviews WHERE trip_id = ?', ['trip-1']));
        $this->expectException(ReviewException::class);
        $reviews->create('passenger', 'trip-1', 'driver', 5, 'Deuxième avis.');
    }

    public function testDriverCannotCompleteBeforeFinalStopArrival(): void
    {
        $this->db->executeStatement('UPDATE trips SET departure_at = ? WHERE id = ?', [(new DateTimeImmutable('-1 hour', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'), 'trip-1']);

        $this->expectException(\App\Application\Trip\DriverTripException::class);
        (new DriverTripService($this->db))->complete('driver', 'trip-1');
    }

    public function testModeratedReviewPreservesUniquenessButLeavesPublicProfile(): void
    {
        $this->db->insert('reviews', [
            'id' => 'review-moderation-1', 'trip_id' => 'trip-1', 'author_id' => 'passenger', 'recipient_id' => 'driver',
            'rating' => 1, 'comment' => 'Avis modéré', 'created_at' => $this->now(), 'moderation_status' => 'visible',
        ]);
        $profiles = new PublicDriverProfileService($this->db);
        self::assertSame(1, (int) $profiles->find('driver')['review_count']);

        $this->db->update('reviews', ['moderation_status' => 'moderated'], ['id' => 'review-moderation-1']);

        self::assertSame(0, (int) $profiles->find('driver')['review_count']);
        self::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM reviews WHERE trip_id = ? AND author_id = ? AND recipient_id = ?', ['trip-1', 'passenger', 'driver']));
    }

    private function now(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
    }
}
