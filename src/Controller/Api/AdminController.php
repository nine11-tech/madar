<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Application\Audit\AuditEventLogger;
use App\Application\Trip\DriverTripException;
use App\Application\Trip\DriverTripService;
use App\Security\AuthenticatedUser;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class AdminController extends AbstractController
{
    public function __construct(private readonly Connection $connection, private readonly AuditEventLogger $audit, private readonly DriverTripService $trips) {}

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

    #[Route('/api/admin/reviews', name: 'api_admin_reviews', methods: ['GET'])]
    public function reviews(): JsonResponse
    {
        $reviews = $this->connection->fetchAllAssociative(<<<'SQL'
SELECT r.id, r.trip_id, r.rating, r.comment, r.moderation_status, r.created_at,
       a.email AS author_email, recipient.email AS recipient_email
FROM reviews r
JOIN users a ON a.id = r.author_id
JOIN users recipient ON recipient.id = r.recipient_id
ORDER BY r.created_at DESC LIMIT 100
SQL);

        return new JsonResponse(['data' => $reviews]);
    }

    #[Route('/api/admin/reviews/{id}', name: 'api_admin_review_moderate', methods: ['DELETE'])]
    public function moderateReview(string $id): JsonResponse
    {
        $review = $this->connection->fetchAssociative('SELECT id, trip_id, rating, moderation_status FROM reviews WHERE id = ?', [$id]);
        if ($review === false) {
            return new JsonResponse(['error' => 'Avis introuvable.'], JsonResponse::HTTP_NOT_FOUND);
        }
        if ($review['moderation_status'] === 'moderated') {
            return new JsonResponse(['data' => ['id' => $id, 'moderation_status' => 'moderated']]);
        }
        $this->connection->update('reviews', ['moderation_status' => 'moderated'], ['id' => $id]);
        $actor = $this->getUser();
        $this->audit->record($actor instanceof AuthenticatedUser ? $actor->getId() : null, 'review.moderated', 'review', $id, ['trip_id' => $review['trip_id'], 'rating' => (int) $review['rating']]);

        return new JsonResponse(['data' => ['id' => $id, 'moderation_status' => 'moderated']]);
    }

    #[Route('/api/admin/trips/{id}/cancel', name: 'api_admin_trip_cancel', methods: ['DELETE'])]
    public function cancelTrip(string $id): JsonResponse
    {
        $trip = $this->connection->fetchAssociative('SELECT driver_id FROM trips WHERE id = ?', [$id]);
        if ($trip === false) {
            return new JsonResponse(['error' => 'Trajet introuvable.'], JsonResponse::HTTP_NOT_FOUND);
        }

        try {
            $result = $this->trips->cancel((string) $trip['driver_id'], $id);
        } catch (DriverTripException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        $actor = $this->getUser();
        $this->audit->record($actor instanceof AuthenticatedUser ? $actor->getId() : null, 'trip.cancelled', 'trip', $result['trip_id'], [
            'cancelled_bookings' => $result['cancelled_bookings'],
            'refunded_minor_units' => $result['refunded_minor_units'],
            'source' => 'admin',
        ]);

        return new JsonResponse(['data' => $result]);
    }
}
