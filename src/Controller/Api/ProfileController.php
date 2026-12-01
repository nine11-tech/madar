<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Application\Audit\AuditEventLogger;
use App\Security\AuthenticatedUser;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class ProfileController extends AbstractController
{
    public function __construct(private readonly Connection $connection, private readonly AuditEventLogger $audit) {}

    #[Route('/api/me', name: 'api_profile_me', methods: ['GET'])]
    public function me(): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof AuthenticatedUser) {
            throw $this->createAccessDeniedException();
        }

        return new JsonResponse(['data' => [
            'id' => $user->getId(),
            'email' => $user->getUserIdentifier(),
            'display_name' => (string) $this->connection->fetchOne('SELECT display_name FROM users WHERE id = ?', [$user->getId()]),
            'roles' => $user->getRoles(),
            'bookings' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM bookings WHERE passenger_id = ?', [$user->getId()]),
            'published_trips' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM trips WHERE driver_id = ?', [$user->getId()]),
        ]]);
    }

    #[Route('/api/me', name: 'api_profile_update', methods: ['PATCH'])]
    public function update(Request $request): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof AuthenticatedUser) {
            throw $this->createAccessDeniedException();
        }
        try {
            $payload = $request->toArray();
        } catch (\JsonException) {
            return new JsonResponse(['error' => 'JSON invalide.'], JsonResponse::HTTP_BAD_REQUEST);
        }
        $displayName = is_string($payload['display_name'] ?? null) ? trim($payload['display_name']) : '';
        if ($displayName === '' || mb_strlen($displayName) > 120 || preg_match('/[\x00-\x1F\x7F]/u', $displayName)) {
            return new JsonResponse(['error' => 'Nom affiché invalide.'], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        }
        $this->connection->executeStatement('UPDATE users SET display_name = ? WHERE id = ?', [$displayName, $user->getId()]);
        $this->audit->record($user->getId(), 'profile.updated', 'user', $user->getId());

        return new JsonResponse(['data' => ['display_name' => $displayName]]);
    }
}
