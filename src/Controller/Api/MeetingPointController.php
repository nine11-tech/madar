<?php

declare(strict_types=1);

namespace App\Controller\Api;

use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

final class MeetingPointController
{
    public function __construct(private readonly Connection $connection) {}

    #[Route('/api/cities/{slug}/meeting-points', name: 'api_city_meeting_points', methods: ['GET'])]
    public function list(string $slug): JsonResponse
    {
        $points = $this->connection->fetchAllAssociative(<<<'SQL'
SELECT mp.id, mp.label, mp.address, mp.latitude, mp.longitude
FROM meeting_points mp JOIN cities c ON c.id = mp.city_id
WHERE c.slug = ? ORDER BY mp.label
SQL, [strtolower(trim($slug))]);

        return new JsonResponse(['data' => $points]);
    }
}
