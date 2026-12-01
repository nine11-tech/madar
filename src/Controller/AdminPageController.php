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
                'audit_events' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM audit_events'),
            ],
            'events' => $this->connection->fetchAllAssociative('SELECT a.event_type, a.entity_type, a.occurred_at, u.email AS actor_email FROM audit_events a LEFT JOIN users u ON u.id = a.actor_id ORDER BY a.occurred_at DESC LIMIT 20'),
            'reviews' => $this->connection->fetchAllAssociative('SELECT r.id, r.rating, r.comment, r.created_at, a.email AS author_email, recipient.email AS recipient_email FROM reviews r JOIN users a ON a.id = r.author_id JOIN users recipient ON recipient.id = r.recipient_id ORDER BY r.created_at DESC LIMIT 20'),
        ]);
    }
}
