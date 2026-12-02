<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Application\Trip\TripSearchService;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class TripController
{
    public function __construct(private readonly TripSearchService $search) {}

    #[Route('/api/trips', name: 'api_trip_search', methods: ['GET'])]
    public function search(Request $request): JsonResponse
    {
        try {
            $query = $request->query->all();
            foreach (['origin', 'destination', 'date', 'passengers'] as $field) {
                if (array_key_exists($field, $query) && !is_string($query[$field])) {
                    throw new InvalidArgumentException('Paramètres de recherche invalides.');
                }
            }
            $passengers = $request->query->get('passengers', '1');
            if (filter_var($passengers, FILTER_VALIDATE_INT) === false) {
                throw new InvalidArgumentException('Nombre de passagers invalide.');
            }
            $trips = $this->search->search(
                (string) $request->query->get('origin', ''),
                (string) $request->query->get('destination', ''),
                $request->query->get('date'),
                (int) $passengers,
            );
        } catch (InvalidArgumentException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
        }

        return new JsonResponse(['data' => $trips]);
    }
}
