<?php

declare(strict_types=1);

namespace App\Controller\Api;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class AdminController extends AbstractController
{
    public function __construct(private readonly Connection $connection) {}

    #[Route('/api/admin/overview', name: 'api_admin_overview', methods: ['GET'])]
    public function overview(): JsonResponse
    {
        return new JsonResponse(['data' => [
            'users' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM users'),
            'vehicles' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM vehicles'),
            'trips_scheduled' => (int) $this->connection->fetchOne("SELECT COUNT(*) FROM trips WHERE status = 'scheduled'"),
            'bookings_confirmed' => (int) $this->connection->fetchOne("SELECT COUNT(*) FROM bookings WHERE status = 'confirmed'"),
            'simulated_revenue_minor_units' => (int) $this->connection->fetchOne("SELECT COALESCE(SUM(amount_minor_units), 0) FROM simulated_payments WHERE status = 'succeeded'"),
            'audit_events' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM audit_events'),
        ]]);
    }

    #[Route('/api/admin/audit-events', name: 'api_admin_audit_events', methods: ['GET'])]
    public function auditEvents(): JsonResponse
    {
        $events = $this->connection->fetchAllAssociative('SELECT a.id, a.event_type, a.entity_type, a.entity_id, a.metadata, a.occurred_at, u.email AS actor_email FROM audit_events a LEFT JOIN users u ON u.id = a.actor_id ORDER BY a.occurred_at DESC LIMIT 100');
        foreach ($events as &$event) {
            $event['metadata'] = json_decode((string) $event['metadata'], true, 512, JSON_THROW_ON_ERROR);
        }
        unset($event);

        return new JsonResponse(['data' => $events]);
    }
}
