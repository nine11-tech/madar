<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Application\Geo\RouteException;
use App\Application\Geo\RoutePlanner;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class GeoController
{
    public function __construct(private readonly RoutePlanner $planner) {}

    #[Route('/api/geo/geocode', name: 'api_geo_geocode', methods: ['POST'])]
    public function geocode(Request $request): JsonResponse
    {
        try {
            $payload = $request->toArray();
            if (!isset($payload['query']) || !is_string($payload['query'])) {
                return new JsonResponse(['error' => 'Recherche géographique invalide.'], JsonResponse::HTTP_UNPROCESSABLE_ENTITY);
            }
            $result = $this->planner->geocode($payload['query']);
        } catch (RouteException $exception) {
            $status = $exception->getMessage() === 'Le service de cartographie est momentanément indisponible.' ? 503 : 422;

            return new JsonResponse(['error' => $exception->getMessage()], $status);
        } catch (\JsonException) {
            return new JsonResponse(['error' => 'JSON invalide.'], 400);
        }

        return new JsonResponse(['data' => $result, 'attribution' => 'Géocodage fourni par Nominatim et données OpenStreetMap.']);
    }
}
