<?php

declare(strict_types=1);

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class AdminPageController extends AbstractController
{
    public function __construct(private readonly Connection $connection) {}

    #[Route('/admin', name: 'admin_dashboard', methods: ['GET'])]
    public function __invoke(): Response
    {
        return $this->render('admin/index.html.twig', [
            'metrics' => [
                'users' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM users'),
                'trips' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM trips'),
                'bookings' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM bookings'),
                'vehicles' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM vehicles'),
                'payments' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM simulated_payments'),
                'audit_events' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM audit_events'),
            ],
            'users' => $this->connection->fetchAllAssociative('SELECT id, display_name, email, roles, created_at FROM users ORDER BY created_at DESC LIMIT 20'),
            'vehicles' => $this->connection->fetchAllAssociative('SELECT v.make, v.model, v.color, v.seat_count, u.display_name AS owner_name FROM vehicles v JOIN users u ON u.id = v.owner_id ORDER BY v.created_at DESC LIMIT 20'),
            'trips' => $this->connection->fetchAllAssociative(<<<'SQL'
SELECT t.id, t.status, t.departure_at, u.display_name AS driver_name,
       (SELECT COUNT(*) FROM trip_stops s WHERE s.trip_id = t.id) AS stop_count,
       (SELECT COUNT(*) FROM bookings b WHERE b.trip_id = t.id AND b.status IN ('confirmed', 'completed')) AS active_bookings
FROM trips t JOIN users u ON u.id = t.driver_id ORDER BY t.departure_at DESC LIMIT 20
SQL),
            'bookings' => $this->connection->fetchAllAssociative(<<<'SQL'
SELECT b.id, b.trip_id, b.status, b.quantity, b.total_minor_units, b.created_at,
       u.display_name AS passenger_name
FROM bookings b JOIN users u ON u.id = b.passenger_id ORDER BY b.created_at DESC LIMIT 20
SQL),
            'payments' => $this->connection->fetchAllAssociative(<<<'SQL'
SELECT p.id, p.booking_id, p.status, p.amount_minor_units, p.created_at,
       u.display_name AS passenger_name
FROM simulated_payments p JOIN bookings b ON b.id = p.booking_id
JOIN users u ON u.id = b.passenger_id ORDER BY p.created_at DESC LIMIT 20
SQL),
            'events' => $this->connection->fetchAllAssociative('SELECT a.event_type, a.entity_type, a.occurred_at, u.email AS actor_email FROM audit_events a LEFT JOIN users u ON u.id = a.actor_id ORDER BY a.occurred_at DESC LIMIT 20'),
            'reviews' => $this->connection->fetchAllAssociative("SELECT r.id, r.rating, r.comment, r.created_at, r.moderation_status, a.email AS author_email, recipient.email AS recipient_email FROM reviews r JOIN users a ON a.id = r.author_id JOIN users recipient ON recipient.id = r.recipient_id WHERE r.moderation_status = 'visible' ORDER BY r.created_at DESC LIMIT 20"),
        ]);
    }
}
