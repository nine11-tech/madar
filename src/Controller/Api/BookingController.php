<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Application\Audit\AuditEventLogger;
use App\Application\Booking\BookingException;
use App\Application\Booking\BookingListService;
use App\Application\Booking\BookingService;
use App\Application\Notification\NotificationService;
use App\Security\AuthenticatedUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class BookingController extends AbstractController
{
    public function __construct(private readonly BookingService $bookings, private readonly BookingListService $listing, private readonly AuditEventLogger $audit, private readonly NotificationService $notifications) {}

    #[Route('/api/bookings', name: 'api_booking_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $user = $this->currentUser();

        return new JsonResponse(['data' => $this->listing->forPassenger($user->getId())]);
    }

    #[Route('/api/bookings', name: 'api_booking_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $user = $this->currentUser();
        try {
            $payload = $request->toArray();
            $receipt = $this->bookings->book(
                $user->getId(),
                (string) ($payload['trip_id'] ?? ''),
                (int) ($payload['origin_position'] ?? -1),
                (int) ($payload['destination_position'] ?? -1),
                (int) ($payload['quantity'] ?? 0),
                (string) $request->headers->get('Idempotency-Key', ''),
            );
        } catch (BookingException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        } catch (\JsonException) {
            return new JsonResponse(['error' => 'JSON invalide.'], JsonResponse::HTTP_BAD_REQUEST);
        }
        $this->audit->record($user->getId(), $receipt->replayed ? 'booking.replayed' : 'booking.created', 'booking', $receipt->bookingId, ['quantity' => $receipt->quantity, 'total_minor_units' => $receipt->totalMinorUnits]);
        if (!$receipt->replayed) {
            $this->notifications->create($user->getId(), 'booking.confirmed', 'Réservation confirmée', 'Votre réservation MADAR est confirmée.');
        }

        return new JsonResponse([
            'data' => [
                'id' => $receipt->bookingId,
                'total_minor_units' => $receipt->totalMinorUnits,
                'quantity' => $receipt->quantity,
                'segment_ids' => $receipt->segmentIds,
            ],
        ], $receipt->replayed ? JsonResponse::HTTP_OK : JsonResponse::HTTP_CREATED);
    }

    #[Route('/api/bookings/{id}', name: 'api_booking_cancel', methods: ['DELETE'])]
    public function cancel(string $id): JsonResponse
    {
        $user = $this->currentUser();
        try {
            $receipt = $this->bookings->cancel($user->getId(), $id);
        } catch (BookingException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], JsonResponse::HTTP_FORBIDDEN);
        }
        $this->audit->record($user->getId(), 'booking.cancelled', 'booking', $receipt->bookingId, ['refunded_minor_units' => $receipt->refundedMinorUnits, 'already_cancelled' => $receipt->alreadyCancelled]);
        if (!$receipt->alreadyCancelled) {
            $this->notifications->create($user->getId(), 'booking.cancelled', 'Réservation annulée', 'Votre réservation a été annulée et le remboursement simulé est enregistré.');
        }

        return new JsonResponse([
            'data' => [
                'id' => $receipt->bookingId,
                'refunded_minor_units' => $receipt->refundedMinorUnits,
                'already_cancelled' => $receipt->alreadyCancelled,
            ],
        ]);
    }

    #[Route('/api/bookings/{id}/cancellation-preview', name: 'api_booking_cancellation_preview', methods: ['GET'])]
    public function cancellationPreview(string $id): JsonResponse
    {
        try {
            $preview = $this->bookings->cancellationPreview($this->currentUser()->getId(), $id);
        } catch (BookingException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], JsonResponse::HTTP_FORBIDDEN);
        }

        return new JsonResponse(['data' => $preview]);
    }

    private function currentUser(): AuthenticatedUser
    {
        $user = $this->getUser();
        if (!$user instanceof AuthenticatedUser) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }
}
