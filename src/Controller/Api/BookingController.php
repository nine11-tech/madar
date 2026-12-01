<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Application\Booking\BookingException;
use App\Application\Booking\BookingService;
use App\Security\AuthenticatedUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class BookingController extends AbstractController
{
    public function __construct(private readonly BookingService $bookings) {}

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

        return new JsonResponse([
            'data' => [
                'id' => $receipt->bookingId,
                'total_minor_units' => $receipt->totalMinorUnits,
                'quantity' => $receipt->quantity,
                'segment_ids' => $receipt->segmentIds,
            ],
        ], JsonResponse::HTTP_CREATED);
    }

    #[Route('/api/bookings/{id}', name: 'api_booking_cancel', methods: ['DELETE'])]
    public function cancel(string $id): JsonResponse
    {
        try {
            $receipt = $this->bookings->cancel($this->currentUser()->getId(), $id);
        } catch (BookingException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], JsonResponse::HTTP_FORBIDDEN);
        }

        return new JsonResponse([
            'data' => [
                'id' => $receipt->bookingId,
                'refunded_minor_units' => $receipt->refundedMinorUnits,
                'already_cancelled' => $receipt->alreadyCancelled,
            ],
        ]);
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
