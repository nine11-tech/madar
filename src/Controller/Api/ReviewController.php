<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Application\Audit\AuditEventLogger;
use App\Application\Review\ReviewException;
use App\Application\Review\ReviewService;
use App\Security\AuthenticatedUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class ReviewController extends AbstractController
{
    public function __construct(private readonly ReviewService $reviews, private readonly AuditEventLogger $audit) {}

    #[Route('/api/reviews', name: 'api_review_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        try {
            $payload = $request->toArray();
            $result = $this->reviews->create($this->user()->getId(), (string) ($payload['trip_id'] ?? ''), (string) ($payload['recipient_id'] ?? ''), (int) ($payload['rating'] ?? 0), (string) ($payload['comment'] ?? ''));
        } catch (ReviewException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        } catch (\JsonException) {
            return new JsonResponse(['error' => 'JSON invalide.'], JsonResponse::HTTP_BAD_REQUEST);
        }
        $this->audit->record($this->user()->getId(), 'review.created', 'review', $result['id'], ['trip_id' => $result['trip_id'], 'rating' => $result['rating']]);

        return new JsonResponse(['data' => $result], JsonResponse::HTTP_CREATED);
    }

    private function user(): AuthenticatedUser
    {
        $user = $this->getUser();
        if (!$user instanceof AuthenticatedUser) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }
}
