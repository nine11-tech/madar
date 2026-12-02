<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Application\Geo\RouteException;
use App\Application\Geo\RoutePlanner;
use App\Application\Geo\WaypointResolver;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class RouteController
{
    public function __construct(private readonly Connection $connection, private readonly RoutePlanner $planner, private readonly WaypointResolver $waypoints) {}

    #[Route('/api/route/preview', name: 'api_route_preview', methods: ['POST'])]
    public function preview(Request $request): JsonResponse
    {
        try {
            $payload = $request->toArray();
            if (isset($payload['trip_id'])) {
                if (!is_string($payload['trip_id']) || !preg_match('/^[a-f0-9-]{36}$/i', $payload['trip_id'])) {
                    throw RouteException::invalid('Trajet invalide.');
                }
                $route = $this->planner->route($this->waypoints->forTrip($payload['trip_id']));
                return new JsonResponse(['data' => $route, 'attribution' => 'Itinéraire fourni par OSRM et données OpenStreetMap.']);
            }
            if (isset($payload['waypoints'])) {
                if (!is_array($payload['waypoints']) || !array_is_list($payload['waypoints']) || count($payload['waypoints']) < 2 || count($payload['waypoints']) > 10) {
                    throw RouteException::invalid('Étapes invalides.');
                }
                $coordinates = [];
                $seen = [];
                foreach ($payload['waypoints'] as $waypoint) {
                    if (!is_array($waypoint) || !is_string($waypoint['city_slug'] ?? null) || isset($seen[$waypoint['city_slug']])) {
                        throw RouteException::invalid('Étapes invalides ou répétées.');
                    }
                    $seen[$waypoint['city_slug']] = true;
                    $coordinates[] = $this->waypoints->resolve($waypoint);
                }
                $route = $this->planner->route($coordinates);
                return new JsonResponse(['data' => $route, 'attribution' => 'Itinéraire fourni par OSRM et données OpenStreetMap.']);
            }
            $slugs = $payload['city_slugs'] ?? [];
            if (!is_array($slugs) || count($slugs) < 2 || count($slugs) > 10) {
                throw RouteException::invalid('Entre 2 et 10 villes sont requises.');
            }
            $coordinates = [];
            $seen = [];
            foreach ($slugs as $slug) {
                if (!is_string($slug)) {
                    throw RouteException::invalid('Étapes invalides.');
                }
                $slug = strtolower(trim($slug));
                if ($slug === '' || isset($seen[$slug])) {
                    throw RouteException::invalid('Étapes invalides ou répétées.');
                }
                $city = $this->connection->fetchAssociative('SELECT name, latitude, longitude FROM cities WHERE slug = ?', [$slug]);
                if ($city === false) {
                    throw RouteException::invalid('Ville inconnue.');
                }
                $seen[$slug] = true;
                $coordinates[] = ['latitude' => (float) $city['latitude'], 'longitude' => (float) $city['longitude']];
            }
            $route = $this->planner->route($coordinates);
        } catch (RouteException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], $exception->getMessage() === 'Le service de cartographie est momentanément indisponible.' ? 503 : 422);
        } catch (\JsonException) {
            return new JsonResponse(['error' => 'JSON invalide.'], 400);
        }

        return new JsonResponse(['data' => $route, 'attribution' => 'Itinéraire fourni par OSRM et données OpenStreetMap.']);
    }
}
