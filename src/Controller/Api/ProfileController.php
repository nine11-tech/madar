<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Security\AuthenticatedUser;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class ProfileController extends AbstractController
{
    public function __construct(private readonly Connection $connection) {}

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
            'roles' => $user->getRoles(),
            'bookings' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM bookings WHERE passenger_id = ?', [$user->getId()]),
            'published_trips' => (int) $this->connection->fetchOne('SELECT COUNT(*) FROM trips WHERE driver_id = ?', [$user->getId()]),
        ]]);
    }
}
