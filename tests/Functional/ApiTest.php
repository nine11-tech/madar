<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use App\Repository\VehicleRepository;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\BrowserKit\AbstractBrowser;

final class ApiTest extends WebTestCase
{
    private Connection $db;
    private AbstractBrowser $client;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->db = self::getContainer()->get('doctrine.dbal.default_connection');
        foreach (['notifications', 'audit_events', 'reviews', 'idempotency_records', 'simulated_payments', 'booking_segments', 'trip_segments', 'trip_stops', 'bookings', 'trips', 'vehicles', 'meeting_points', 'cities', 'users'] as $table) {
            $this->db->executeStatement('DELETE FROM '.$table);
        }
    }

    public function testRegistrationAndJsonLogin(): void
    {
        $this->client->request(Request::METHOD_POST, '/api/register', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode([
            'email' => 'new-user@test.local',
            'display_name' => 'Nouvel utilisateur',
            'password' => 'a-strong-password-123',
        ], JSON_THROW_ON_ERROR));

        self::assertSame(201, $this->client->getResponse()->getStatusCode(), $this->client->getResponse()->getContent());
        self::assertSame('new-user@test.local', json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR)['email']);

        $this->client->request(Request::METHOD_POST, '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode([
            'email' => 'new-user@test.local',
            'password' => 'a-strong-password-123',
        ], JSON_THROW_ON_ERROR));

        self::assertResponseIsSuccessful();
        self::assertSame('new-user@test.local', json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR)['data']['email']);
    }

    public function testBookingEndpointRequiresAuthentication(): void
    {
        $this->client->request(Request::METHOD_POST, '/api/bookings', server: ['CONTENT_TYPE' => 'application/json'], content: '{}');

        self::assertResponseStatusCodeSame(401);
    }

    public function testAuthenticatedUserCanBookThroughTheHttpApi(): void
    {
        $now = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
        $future = (new DateTimeImmutable('+1 day', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
        $this->db->insert('users', ['id' => 'driver', 'email' => 'driver@test.local', 'display_name' => 'Driver', 'password_hash' => 'test', 'roles' => '["ROLE_USER"]', 'created_at' => $now]);
        $this->db->insert('cities', ['id' => 'city-a', 'name' => 'Agadir', 'slug' => 'agadir', 'latitude' => 30, 'longitude' => -9]);
        $this->db->insert('cities', ['id' => 'city-b', 'name' => 'Essaouira', 'slug' => 'essaouira', 'latitude' => 31, 'longitude' => -9]);
        $this->db->insert('trips', ['id' => 'trip-1', 'driver_id' => 'driver', 'status' => 'scheduled', 'departure_at' => $future, 'created_at' => $now]);
        foreach ([['stop-a', 'city-a', 0], ['stop-b', 'city-b', 1]] as $stop) {
            $this->db->insert('trip_stops', ['id' => $stop[0], 'trip_id' => 'trip-1', 'city_id' => $stop[1], 'position' => $stop[2], 'arrival_at' => $future, 'departure_at' => $future]);
        }
        $this->db->insert('trip_segments', ['id' => 'segment-a', 'trip_id' => 'trip-1', 'origin_stop_id' => 'stop-a', 'destination_stop_id' => 'stop-b', 'sequence_no' => 0, 'capacity' => 1, 'price_minor_units' => 3500]);

        $this->client->request(Request::METHOD_POST, '/api/register', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => 'passenger@test.local', 'display_name' => 'Passenger', 'password' => 'a-strong-password-123'], JSON_THROW_ON_ERROR));
        $this->client->request(Request::METHOD_POST, '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => 'passenger@test.local', 'password' => 'a-strong-password-123'], JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();
        $this->client->request(Request::METHOD_POST, '/api/bookings', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_IDEMPOTENCY_KEY' => 'csrf-check-1'], content: '{}');
        self::assertResponseStatusCodeSame(419);
        $this->enableCsrf();

        $this->client->request(Request::METHOD_POST, '/api/bookings', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_IDEMPOTENCY_KEY' => 'http-booking-1'], content: json_encode(['trip_id' => 'trip-1', 'origin_position' => 0, 'destination_position' => 1, 'quantity' => 1], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(201);
        $createdResponse = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(3500, $createdResponse['data']['total_minor_units']);

        $this->client->request(Request::METHOD_POST, '/api/bookings', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_IDEMPOTENCY_KEY' => 'http-booking-1'], content: json_encode(['trip_id' => 'trip-1', 'origin_position' => 0, 'destination_position' => 1, 'quantity' => 1], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(200);
        $replayedResponse = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame($createdResponse['data']['id'], $replayedResponse['data']['id']);
        self::assertFalse($createdResponse['data']['replayed']);
        self::assertTrue($replayedResponse['data']['replayed']);
        self::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM bookings'));
        self::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM simulated_payments'));
        self::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM notifications WHERE type = ?', ['booking.confirmed']));
        self::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM audit_events WHERE event_type = ?', ['booking.created']));
        self::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM audit_events WHERE event_type = ?', ['booking.replayed']));

        $this->client->request(Request::METHOD_GET, '/api/bookings');
        self::assertResponseIsSuccessful();
        self::assertCount(1, json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR)['data']);
        $bookingId = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR)['data'][0]['id'];
        $this->client->request(Request::METHOD_GET, '/api/bookings/'.$bookingId.'/cancellation-preview');
        self::assertResponseIsSuccessful();
        self::assertSame('passenger_full_refund_before_departure', json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR)['data']['policy']);
        $this->client->request(Request::METHOD_GET, '/api/notifications');
        self::assertResponseIsSuccessful();
        self::assertNotEmpty(json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR)['data']);
    }

    public function testAuthenticatedDriverCanPublishVehicleAndMultiStopTrip(): void
    {
        $future = new DateTimeImmutable('+1 day', new DateTimeZone('UTC'));
        foreach ([['city-a', 'Agadir', 'agadir'], ['city-b', 'Essaouira', 'essaouira'], ['city-c', 'Marrakech', 'marrakech']] as $city) {
            $this->db->insert('cities', ['id' => $city[0], 'name' => $city[1], 'slug' => $city[2], 'latitude' => 30, 'longitude' => -9]);
        }
        $this->db->insert('meeting_points', ['id' => 'point-a', 'city_id' => 'city-a', 'label' => 'Gare routière', 'address' => 'Boulevard Mohammed V', 'latitude' => 30, 'longitude' => -9, 'created_at' => $future->format('Y-m-d H:i:s.u')]);
        $this->client->request(Request::METHOD_GET, '/api/cities/agadir/meeting-points');
        self::assertResponseIsSuccessful();
        self::assertCount(1, json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR)['data']);
        $this->client->request(Request::METHOD_POST, '/api/register', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => 'driver-new@test.local', 'display_name' => 'Driver', 'password' => 'a-strong-password-123'], JSON_THROW_ON_ERROR));
        $this->client->request(Request::METHOD_POST, '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => 'driver-new@test.local', 'password' => 'a-strong-password-123'], JSON_THROW_ON_ERROR));
        $this->enableCsrf();

        $this->client->request(Request::METHOD_POST, '/api/vehicles', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['make' => 'Dacia', 'model' => 'Logan', 'color' => 'Vert forêt', 'seat_count' => 3], JSON_THROW_ON_ERROR));
        self::assertSame(201, $this->client->getResponse()->getStatusCode(), $this->client->getResponse()->getContent());
        $vehicleId = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR)['data']['vehicle_id'];
        $vehicles = self::getContainer()->get(VehicleRepository::class);
        self::assertCount(1, $vehicles->findForOwner((string) $this->db->fetchOne('SELECT id FROM users WHERE email = ?', ['driver-new@test.local'])));
        self::assertSame($vehicleId, $vehicles->find($vehicleId)?->getId());
        self::assertSame('Dacia', $vehicles->find($vehicleId)?->getMake());
        $this->client->request(Request::METHOD_POST, '/api/vehicles', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['make' => 'Dacia', 'model' => 'Logan', 'color' => 'Vert', 'seat_count' => ['3']], JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $vehicles->findForOwner((string) $this->db->fetchOne('SELECT id FROM users WHERE email = ?', ['driver-new@test.local'])));
        $times = [$future->format(DATE_ATOM), $future->modify('+2 hours')->format(DATE_ATOM), $future->modify('+4 hours')->format(DATE_ATOM)];

        $this->client->request(Request::METHOD_POST, '/api/driver/trips', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['vehicle_id' => $vehicleId, 'departure_at' => $times[0], 'stops' => [['city_slug' => 'agadir', 'arrival_at' => $times[0], 'departure_at' => $times[1]], ['city_slug' => 'essaouira', 'arrival_at' => $times[1], 'departure_at' => $times[1]]], 'segment_prices' => [3500]], JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM trips'));

        $this->client->request(Request::METHOD_POST, '/api/driver/trips', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['vehicle_id' => $vehicleId, 'departure_at' => $times[0], 'stops' => [['city_slug' => 'agadir', 'arrival_at' => $times[0], 'departure_at' => $times[0]], ['city_slug' => 'essaouira', 'arrival_at' => $times[1], 'departure_at' => $times[1]], ['city_slug' => 'marrakech', 'arrival_at' => $times[2], 'departure_at' => $times[2]]], 'segment_prices' => [3500, 4500]], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(201);
        $published = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR)['data'];
        self::assertSame(2, $published['segment_count']);
        $this->client->request(Request::METHOD_GET, '/api/driver/trips/'.$published['id'].'/manifest');
        self::assertResponseIsSuccessful();
        self::assertCount(3, json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR)['data']['stops']);
        $this->client->request(Request::METHOD_GET, '/api/driver/analytics');
        self::assertResponseIsSuccessful();
        $analytics = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR)['data'];
        self::assertSame(1, $analytics['trips']);
        self::assertCount(2, $analytics['segments']);
        self::assertSame(3, $analytics['segments'][0]['available_seats']);
    }

    public function testPublicTripSearchReturnsOnlyAvailablePortions(): void
    {
        $now = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
        $future = (new DateTimeImmutable('+1 day', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
        $this->db->insert('users', ['id' => 'driver', 'email' => 'driver@test.local', 'display_name' => 'Driver', 'password_hash' => 'test', 'roles' => '["ROLE_USER"]', 'created_at' => $now]);
        foreach ([['city-a', 'Agadir', 'agadir'], ['city-b', 'Essaouira', 'essaouira']] as $city) {
            $this->db->insert('cities', ['id' => $city[0], 'name' => $city[1], 'slug' => $city[2], 'latitude' => 30, 'longitude' => -9]);
        }
        $this->db->insert('trips', ['id' => 'trip-1', 'driver_id' => 'driver', 'status' => 'scheduled', 'departure_at' => $future, 'created_at' => $now]);
        $this->db->insert('trip_stops', ['id' => 'stop-a', 'trip_id' => 'trip-1', 'city_id' => 'city-a', 'position' => 0, 'arrival_at' => $future, 'departure_at' => $future]);
        $this->db->insert('trip_stops', ['id' => 'stop-b', 'trip_id' => 'trip-1', 'city_id' => 'city-b', 'position' => 1, 'arrival_at' => $future, 'departure_at' => $future]);
        $this->db->insert('trip_segments', ['id' => 'segment-a', 'trip_id' => 'trip-1', 'origin_stop_id' => 'stop-a', 'destination_stop_id' => 'stop-b', 'sequence_no' => 0, 'capacity' => 2, 'price_minor_units' => 3500]);

        $this->client->request(Request::METHOD_GET, '/api/trips?origin=agadir&destination=essaouira');

        self::assertResponseIsSuccessful();
        $data = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR)['data'];
        self::assertCount(1, $data);
        self::assertSame(2, (int) $data[0]['available_seats']);

        $this->client->request(Request::METHOD_GET, '/api/trips?origin[]=agadir&destination=essaouira');
        self::assertResponseStatusCodeSame(422);
        $this->client->request(Request::METHOD_GET, '/api/trips?origin=agadir&destination=essaouira&passengers[]=2');
        self::assertResponseStatusCodeSame(422);

        $this->client->request(Request::METHOD_GET, '/trips/trip-1');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Itinéraire', $this->client->getResponse()->getContent());
    }

    public function testLandingAndSearchPagesRenderAccessibleFrenchSurface(): void
    {
        $this->db->insert('cities', ['id' => 'city-a', 'name' => 'Agadir', 'slug' => 'agadir', 'latitude' => 30, 'longitude' => -9]);
        $this->db->insert('cities', ['id' => 'city-b', 'name' => 'Marrakech', 'slug' => 'marrakech', 'latitude' => 31, 'longitude' => -8]);

        $this->client->request(Request::METHOD_GET, '/');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('La route', $this->client->getResponse()->getContent());
        self::assertStringContainsString('Choisir une ville', $this->client->getResponse()->getContent());

        $this->client->request(Request::METHOD_GET, '/search?origin=agadir&destination=marrakech');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Aucun trajet', $this->client->getResponse()->getContent());
        $this->client->request(Request::METHOD_GET, '/auth');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Créer un compte', $this->client->getResponse()->getContent());
    }

    public function testHealthEndpointsAndSecurityHeadersAreExposed(): void
    {
        $this->client->request(Request::METHOD_GET, '/health/live');
        self::assertResponseIsSuccessful();
        self::assertSame('ok', json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR)['status']);
        self::assertSame('DENY', $this->client->getResponse()->headers->get('X-Frame-Options'));
        self::assertStringContainsString("frame-ancestors 'none'", (string) $this->client->getResponse()->headers->get('Content-Security-Policy'));

        $this->client->request(Request::METHOD_GET, '/health/ready');
        self::assertResponseIsSuccessful();
        self::assertSame('ready', json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR)['status']);
    }

    public function testProfileAndAdminAuthorizationAreServerSide(): void
    {
        $this->client->request(Request::METHOD_GET, '/api/admin/overview');
        self::assertResponseStatusCodeSame(401);

        $this->client->request(Request::METHOD_POST, '/api/register', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => 'admin-check@test.local', 'display_name' => 'Admin Check', 'password' => 'a-strong-password-123'], JSON_THROW_ON_ERROR));
        $this->client->request(Request::METHOD_POST, '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => 'admin-check@test.local', 'password' => 'a-strong-password-123'], JSON_THROW_ON_ERROR));
        $this->enableCsrf();
        $this->client->request(Request::METHOD_GET, '/api/me');
        self::assertResponseIsSuccessful();
        self::assertSame('admin-check@test.local', json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR)['data']['email']);
        $this->client->request(Request::METHOD_PATCH, '/api/me', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['display_name' => 'Profil actualisé', 'roles' => ['ROLE_ADMIN']], JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();
        self::assertSame('Profil actualisé', $this->db->fetchOne('SELECT display_name FROM users WHERE email = ?', ['admin-check@test.local']));
        self::assertSame('["ROLE_USER"]', $this->db->fetchOne('SELECT roles FROM users WHERE email = ?', ['admin-check@test.local']));
        $this->client->request(Request::METHOD_GET, '/admin');
        self::assertResponseStatusCodeSame(403);
        $this->client->request(Request::METHOD_DELETE, '/api/admin/reviews/nonexistent-review');
        self::assertResponseStatusCodeSame(403);

        $this->db->executeStatement('UPDATE users SET roles = ? WHERE email = ?', [json_encode(['ROLE_ADMIN'], JSON_THROW_ON_ERROR), 'admin-check@test.local']);
        $this->client->request(Request::METHOD_POST, '/api/logout');
        $this->client->request(Request::METHOD_POST, '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => 'admin-check@test.local', 'password' => 'a-strong-password-123'], JSON_THROW_ON_ERROR));
        $this->enableCsrf();
        $this->client->request(Request::METHOD_GET, '/api/admin/overview');
        self::assertResponseIsSuccessful();
        self::assertArrayHasKey('users', json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR)['data']);
        $this->client->request(Request::METHOD_GET, '/api/admin/audit-events');
        self::assertResponseIsSuccessful();
        self::assertIsArray(json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR)['data']);
        $this->client->request(Request::METHOD_GET, '/api/admin/reviews');
        self::assertResponseIsSuccessful();
        self::assertIsArray(json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR)['data']);
        $this->client->request(Request::METHOD_GET, '/admin');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Administration', $this->client->getResponse()->getContent());
        self::assertStringContainsString('Avis récents', $this->client->getResponse()->getContent());
    }

    public function testAdminCanCancelScheduledTripButNormalUserCannot(): void
    {
        $now = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
        $future = (new DateTimeImmutable('+1 day', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
        $password = password_hash('test', PASSWORD_BCRYPT);
        $this->db->insert('users', ['id' => 'driver', 'email' => 'driver@test.local', 'display_name' => 'Driver', 'password_hash' => $password, 'roles' => '["ROLE_USER"]', 'created_at' => $now]);
        $this->db->insert('users', ['id' => 'normal', 'email' => 'normal@test.local', 'display_name' => 'Normal', 'password_hash' => $password, 'roles' => '["ROLE_USER"]', 'created_at' => $now]);
        $this->db->insert('users', ['id' => 'admin', 'email' => 'admin@test.local', 'display_name' => 'Admin', 'password_hash' => $password, 'roles' => '["ROLE_ADMIN"]', 'created_at' => $now]);
        $this->db->insert('trips', ['id' => 'admin-trip', 'driver_id' => 'driver', 'status' => 'scheduled', 'departure_at' => $future, 'created_at' => $now]);

        $this->client->request(Request::METHOD_POST, '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => 'normal@test.local', 'password' => 'test'], JSON_THROW_ON_ERROR));
        $this->enableCsrf();
        $this->client->request(Request::METHOD_DELETE, '/api/admin/trips/admin-trip/cancel');
        self::assertResponseStatusCodeSame(403);

        $this->client->request(Request::METHOD_POST, '/api/logout');
        $this->client->request(Request::METHOD_POST, '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => 'admin@test.local', 'password' => 'test'], JSON_THROW_ON_ERROR));
        $this->enableCsrf();
        $this->client->request(Request::METHOD_DELETE, '/api/admin/trips/admin-trip/cancel');
        self::assertResponseIsSuccessful();
        self::assertSame('cancelled', $this->db->fetchOne('SELECT status FROM trips WHERE id = ?', ['admin-trip']));
        self::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM audit_events WHERE event_type = ? AND entity_id = ?', ['trip.cancelled', 'admin-trip']));
    }

    public function testAuthenticatedDashboardRendersPersonalizedData(): void
    {
        $this->client->request(Request::METHOD_POST, '/api/register', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => 'dashboard@test.local', 'display_name' => 'Dashboard', 'password' => 'a-strong-password-123'], JSON_THROW_ON_ERROR));
        $this->client->request(Request::METHOD_POST, '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => 'dashboard@test.local', 'password' => 'a-strong-password-123'], JSON_THROW_ON_ERROR));
        $this->client->request(Request::METHOD_GET, '/dashboard');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Votre espace', $this->client->getResponse()->getContent());
        self::assertStringContainsString('dashboard@test.local', $this->client->getResponse()->getContent());
        $this->client->request(Request::METHOD_GET, '/driver/publish');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Publier le trajet', $this->client->getResponse()->getContent());
    }

    public function testDashboardShowsOnlyUnreviewedPassengersForOwnedCompletedTrips(): void
    {
        $now = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
        $passwordHash = password_hash('test', PASSWORD_BCRYPT);
        $this->db->insert('users', ['id' => 'driver', 'email' => 'driver@test.local', 'display_name' => 'Conducteur', 'password_hash' => $passwordHash, 'roles' => '["ROLE_USER"]', 'created_at' => $now]);
        $this->db->insert('users', ['id' => 'passenger', 'email' => 'passenger@test.local', 'display_name' => 'Passager visible', 'password_hash' => $passwordHash, 'roles' => '["ROLE_USER"]', 'created_at' => $now]);
        $this->db->insert('users', ['id' => 'reviewed', 'email' => 'reviewed@test.local', 'display_name' => 'Passager déjà évalué', 'password_hash' => $passwordHash, 'roles' => '["ROLE_USER"]', 'created_at' => $now]);
        $this->db->insert('trips', ['id' => 'completed-trip', 'driver_id' => 'driver', 'status' => 'completed', 'departure_at' => $now, 'created_at' => $now]);
        foreach ([['booking-visible', 'passenger'], ['booking-reviewed', 'reviewed']] as [$bookingId, $passengerId]) {
            $this->db->insert('bookings', ['id' => $bookingId, 'trip_id' => 'completed-trip', 'passenger_id' => $passengerId, 'origin_position' => 0, 'destination_position' => 1, 'quantity' => 1, 'total_minor_units' => 3500, 'status' => 'completed', 'created_at' => $now]);
        }
        $this->db->insert('reviews', ['id' => 'existing-review', 'trip_id' => 'completed-trip', 'author_id' => 'driver', 'recipient_id' => 'reviewed', 'rating' => 5, 'comment' => 'Merci.', 'created_at' => $now]);

        $this->client->request(Request::METHOD_POST, '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => 'driver@test.local', 'password' => 'test'], JSON_THROW_ON_ERROR));
        $this->client->request(Request::METHOD_GET, '/dashboard');

        self::assertResponseIsSuccessful();
        $content = $this->client->getResponse()->getContent();
        self::assertStringContainsString('Passager visible', $content);
        self::assertStringNotContainsString('Passager déjà évalué', $content);

        $this->client->request(Request::METHOD_POST, '/api/logout');
        $this->client->request(Request::METHOD_POST, '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => 'passenger@test.local', 'password' => 'test'], JSON_THROW_ON_ERROR));
        $this->client->request(Request::METHOD_GET, '/dashboard');
        self::assertStringNotContainsString('data-review-recipient="passenger"', $this->client->getResponse()->getContent());
    }

    private function enableCsrf(): void
    {
        $this->client->request(Request::METHOD_GET, '/api/csrf-token');
        self::assertResponseIsSuccessful();
        $token = json_decode($this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR)['data']['token'];
        $this->client->setServerParameter('HTTP_X_CSRF_TOKEN', $token);
    }
}
