<?php

declare(strict_types=1);

namespace App\Controller;

use App\Application\Notification\NotificationService;
use App\Application\Trip\DriverAnalyticsService;
use App\Security\AuthenticatedUser;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class DashboardController extends AbstractController
{
    public function __construct(private readonly Connection $connection, private readonly NotificationService $notifications, private readonly DriverAnalyticsService $analytics) {}

    #[Route('/dashboard', name: 'dashboard', methods: ['GET'])]
    public function __invoke(): Response
    {
        $user = $this->getUser();
        if (!$user instanceof AuthenticatedUser) {
            throw $this->createAccessDeniedException();
        }

        $publishedTrips = $this->connection->fetchAllAssociative("SELECT t.id, t.status, t.departure_at, (SELECT arrival_at FROM trip_stops WHERE trip_id = t.id ORDER BY position DESC LIMIT 1) AS final_arrival_at, COUNT(DISTINCT b.id) AS reservations FROM trips t LEFT JOIN bookings b ON b.trip_id = t.id AND b.status IN ('confirmed', 'completed') WHERE t.driver_id = ? GROUP BY t.id ORDER BY t.departure_at DESC LIMIT 8", [$user->getId()]);
        $passengerReviews = [];
        $visibleTripIds = array_column($publishedTrips, 'id');
        if ($visibleTripIds !== []) {
            foreach ($this->connection->fetchAllAssociative(<<<'SQL'
SELECT DISTINCT b.trip_id, b.passenger_id, u.display_name AS passenger_name
FROM bookings b
JOIN trips t ON t.id = b.trip_id
JOIN users u ON u.id = b.passenger_id
WHERE t.driver_id = ? AND b.trip_id IN (?) AND t.status = 'completed' AND b.status IN ('confirmed', 'completed')
  AND NOT EXISTS (
      SELECT 1 FROM reviews r
      WHERE r.trip_id = b.trip_id AND r.author_id = t.driver_id AND r.recipient_id = b.passenger_id
  )
ORDER BY b.trip_id, u.display_name
SQL, [$user->getId(), $visibleTripIds], [ParameterType::STRING, ArrayParameterType::STRING]) as $passenger) {
                $passengerReviews[$passenger['trip_id']][] = $passenger;
            }
        }

        return $this->render('dashboard/index.html.twig', [
            'email' => $user->getUserIdentifier(),
            'displayName' => (string) $this->connection->fetchOne('SELECT display_name FROM users WHERE id = ?', [$user->getId()]),
            'analytics' => $this->analytics->forDriver($user->getId()),
            'bookings' => $this->connection->fetchAllAssociative(<<<'SQL'
SELECT b.id, b.status, b.total_minor_units, b.quantity, t.id AS trip_id, t.driver_id, t.departure_at,
       EXISTS(SELECT 1 FROM reviews r WHERE r.trip_id = t.id AND r.author_id = b.passenger_id AND r.recipient_id = t.driver_id) AS has_review,
       c1.name AS origin_name, c2.name AS destination_name
FROM bookings b JOIN trips t ON t.id = b.trip_id
JOIN trip_stops s1 ON s1.trip_id = t.id AND s1.position = b.origin_position
JOIN trip_stops s2 ON s2.trip_id = t.id AND s2.position = b.destination_position
JOIN cities c1 ON c1.id = s1.city_id JOIN cities c2 ON c2.id = s2.city_id
WHERE b.passenger_id = ? ORDER BY t.departure_at DESC LIMIT 12
SQL, [$user->getId()]),
            'publishedTrips' => $publishedTrips,
            'passengerReviews' => $passengerReviews,
            'notifications' => $this->notifications->list($user->getId()),
        ]);
    }
}
