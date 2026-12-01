<?php

declare(strict_types=1);

namespace App\Application\Geo;

use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class RoutePlanner
{
    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly CacheInterface $cache,
        private readonly string $nominatimBaseUrl,
        private readonly string $osrmBaseUrl,
        #[Autowire(service: 'limiter.geo_provider')]
        private readonly ?RateLimiterFactory $geoProviderLimiter = null,
    ) {}

    /** @return array{latitude: float, longitude: float, label: string} */
    public function geocode(string $query): array
    {
        $query = trim($query);
        if ($query === '' || mb_strlen($query) > 160) {
            throw RouteException::invalid('Recherche géographique invalide.');
        }
        $key = 'madar_geo_'.hash('sha256', mb_strtolower($query));

        return $this->cache->get($key, function () use ($query): array {
            if ($this->geoProviderLimiter !== null && !$this->geoProviderLimiter->create('nominatim-global')->consume(1)->isAccepted()) {
                throw RouteException::unavailable();
            }
            try {
                $response = $this->http->request('GET', rtrim($this->nominatimBaseUrl, '/').'/search', [
                    'query' => ['q' => $query, 'format' => 'jsonv2', 'limit' => 1],
                    'headers' => ['User-Agent' => 'MADAR/1.0 (regional mobility prototype)'],
                    'timeout' => 3.0,
                    'max_duration' => 5.0,
                ]);
                $items = $response->toArray();
            } catch (ExceptionInterface) {
                throw RouteException::unavailable();
            }
            if ($items === [] || !isset($items[0]['lat'], $items[0]['lon'])) {
                throw RouteException::invalid('Lieu introuvable.');
            }

            $latitude = (float) $items[0]['lat'];
            $longitude = (float) $items[0]['lon'];
            // MADAR is a Moroccan regional service; reject results outside Morocco's
            // broad bounding box before they can become meeting-point coordinates.
            if ($latitude < 20.0 || $latitude > 36.5 || $longitude < -18.5 || $longitude > -0.5) {
                throw RouteException::invalid('Le lieu doit se trouver au Maroc.');
            }

            return ['latitude' => $latitude, 'longitude' => $longitude, 'label' => (string) ($items[0]['display_name'] ?? $query)];
        });
    }

    /** @param list<array{latitude: float|int, longitude: float|int}> $coordinates */
    /** @return array{distance_meters: float, duration_seconds: float, geometry: array<mixed>, legs: list<array{distance_meters: float, duration_seconds: float, suggested_fare_minor_units: int}>} */
    public function route(array $coordinates): array
    {
        if (count($coordinates) < 2 || count($coordinates) > 10) {
            throw RouteException::invalid('Un itinéraire doit contenir entre 2 et 10 étapes.');
        }
        $parts = [];
        foreach ($coordinates as $coordinate) {
            if (!isset($coordinate['latitude'], $coordinate['longitude']) || abs((float) $coordinate['latitude']) > 90 || abs((float) $coordinate['longitude']) > 180) {
                throw RouteException::invalid('Coordonnée géographique invalide.');
            }
            $parts[] = sprintf('%.6F,%.6F', (float) $coordinate['longitude'], (float) $coordinate['latitude']);
        }
        $url = rtrim($this->osrmBaseUrl, '/').'/route/v1/driving/'.implode(';', $parts);
        $key = 'madar_route_v2_'.hash('sha256', $url);
        $expectedLegs = count($coordinates) - 1;

        return $this->cache->get($key, function () use ($url, $expectedLegs): array {
            try {
                $response = $this->http->request('GET', $url, [
                    'query' => ['overview' => 'full', 'geometries' => 'geojson', 'steps' => 'false'],
                    'timeout' => 4.0,
                    'max_duration' => 7.0,
                ]);
                $payload = $response->toArray();
            } catch (ExceptionInterface) {
                throw RouteException::unavailable();
            }
            if (($payload['code'] ?? null) !== 'Ok' || !isset($payload['routes'][0]) || !is_array($payload['routes'][0])) {
                throw RouteException::unavailable();
            }
            $route = $payload['routes'][0];
            if (!$this->isFiniteNonNegativeNumber($route['distance'] ?? null)
                || !$this->isFiniteNonNegativeNumber($route['duration'] ?? null)
                || !is_array($route['geometry']['coordinates'] ?? null)
                || !isset($route['legs'])
                || !is_array($route['legs'])
                || count($route['legs']) !== $expectedLegs
            ) {
                throw RouteException::unavailable();
            }

            $legs = [];
            foreach ($route['legs'] as $leg) {
                if (!is_array($leg)
                    || !$this->isFiniteNonNegativeNumber($leg['distance'] ?? null)
                    || !$this->isFiniteNonNegativeNumber($leg['duration'] ?? null)
                ) {
                    throw RouteException::unavailable();
                }
                $distance = (float) $leg['distance'];
                $distanceMetersForFare = (int) ceil($distance);
                $legs[] = [
                    'distance_meters' => $distance,
                    'duration_seconds' => (float) $leg['duration'],
                    // 0.35 DH/km = 35 centimes/km, with a 10 DH minimum.
                    'suggested_fare_minor_units' => max(1000, intdiv($distanceMetersForFare * 35 + 999, 1000)),
                ];
            }

            return [
                'distance_meters' => (float) $route['distance'],
                'duration_seconds' => (float) $route['duration'],
                'geometry' => $route['geometry']['coordinates'],
                'legs' => $legs,
            ];
        });
    }

    private function isFiniteNonNegativeNumber(mixed $value): bool
    {
        return (is_int($value) || is_float($value)) && is_finite((float) $value) && $value >= 0;
    }
}
