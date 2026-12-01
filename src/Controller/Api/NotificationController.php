<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Application\Notification\NotificationService;
use App\Security\AuthenticatedUser;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class NotificationController extends AbstractController
{
    public function __construct(private readonly NotificationService $notifications) {}

    #[Route('/api/notifications', name: 'api_notifications_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        return new JsonResponse(['data' => $this->notifications->list($this->user()->getId())]);
    }

    #[Route('/api/notifications/{id}/read', name: 'api_notification_read', methods: ['POST'])]
    public function read(string $id): JsonResponse
    {
        if (!$this->notifications->markRead($this->user()->getId(), $id)) {
            return new JsonResponse(['error' => 'Notification introuvable ou déjà lue.'], JsonResponse::HTTP_NOT_FOUND);
        }

        return new JsonResponse(['data' => ['id' => $id, 'read' => true]]);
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
