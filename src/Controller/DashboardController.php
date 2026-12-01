<?php

declare(strict_types=1);

namespace App\Controller;

use App\Application\Notification\NotificationService;
use App\Security\AuthenticatedUser;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class DashboardController extends AbstractController
{
    public function __construct(private readonly Connection $connection, private readonly NotificationService $notifications) {}

    #[Route('/dashboard', name: 'dashboard', methods: ['GET'])]
    public function __invoke(): Response
    {
        $user = $this->getUser();
        if (!$user instanceof AuthenticatedUser) {
            throw $this->createAccessDeniedException();
        }

        return $this->render('dashboard/index.html.twig', [
            'email' => $user->getUserIdentifier(),
            'bookings' => $this->connection->fetchAllAssociative(<<<'SQL'
SELECT b.id, b.status, b.total_minor_units, t.departure_at, c1.name AS origin_name, c2.name AS destination_name
FROM bookings b JOIN trips t ON t.id = b.trip_id
JOIN trip_stops s1 ON s1.trip_id = t.id AND s1.position = b.origin_position
JOIN trip_stops s2 ON s2.trip_id = t.id AND s2.position = b.destination_position
JOIN cities c1 ON c1.id = s1.city_id JOIN cities c2 ON c2.id = s2.city_id
WHERE b.passenger_id = ? ORDER BY t.departure_at DESC LIMIT 12
SQL, [$user->getId()]),
            'publishedTrips' => $this->connection->fetchAllAssociative('SELECT t.id, t.status, t.departure_at, COUNT(DISTINCT bs.booking_id) AS reservations FROM trips t LEFT JOIN trip_segments ts ON ts.trip_id = t.id LEFT JOIN booking_segments bs ON bs.segment_id = ts.id WHERE t.driver_id = ? GROUP BY t.id ORDER BY t.departure_at DESC LIMIT 8', [$user->getId()]),
            'notifications' => $this->notifications->list($user->getId()),
        ]);
    }
}
