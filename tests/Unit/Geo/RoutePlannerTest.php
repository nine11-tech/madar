<?php

declare(strict_types=1);

namespace App\Tests\Unit\Geo;

use App\Application\Geo\RoutePlanner;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class RoutePlannerTest extends TestCase
{
    public function testRouteUsesConfiguredOsrmAndReturnsGeometry(): void
    {
        $http = new MockHttpClient(static function (string $method, string $url): MockResponse {
            self::assertSame('GET', $method);
            self::assertStringContainsString('/route/v1/driving/-9.590000,30.420000;-8.000000,31.630000', $url);

            return new MockResponse(json_encode(['code' => 'Ok', 'routes' => [['distance' => 240000, 'duration' => 10800, 'geometry' => ['coordinates' => [[-9.59, 30.42], [-8, 31.63]]], 'legs' => [['distance' => 240000, 'duration' => 10800]]]]], JSON_THROW_ON_ERROR));
        });
        $planner = new RoutePlanner($http, new ArrayAdapter(), 'https://nominatim.test', 'https://router.test');

        $route = $planner->route([['latitude' => 30.42, 'longitude' => -9.59], ['latitude' => 31.63, 'longitude' => -8.0]]);

        self::assertSame(240000.0, $route['distance_meters']);
        self::assertCount(2, $route['geometry']);
        self::assertSame([['distance_meters' => 240000.0, 'duration_seconds' => 10800.0, 'suggested_fare_minor_units' => 8400]], $route['legs']);
    }

    public function testRouteRejectsResponseWithWrongLegCount(): void
    {
        $http = new MockHttpClient(static fn (): MockResponse => new MockResponse(json_encode([
            'code' => 'Ok',
            'routes' => [['distance' => 1000, 'duration' => 60, 'geometry' => ['coordinates' => []], 'legs' => []]],
        ], JSON_THROW_ON_ERROR)));
        $planner = new RoutePlanner($http, new ArrayAdapter(), 'https://nominatim.test', 'https://router.test');

        $this->expectExceptionMessage('Le service de cartographie est momentanément indisponible.');
        $planner->route([['latitude' => 30.42, 'longitude' => -9.59], ['latitude' => 31.63, 'longitude' => -8.0]]);
    }

    public function testRouteRejectsInvalidLegValues(): void
    {
        $http = new MockHttpClient(static fn (): MockResponse => new MockResponse(json_encode([
            'code' => 'Ok',
            'routes' => [['distance' => 1000, 'duration' => 60, 'geometry' => ['coordinates' => []], 'legs' => [['distance' => -1, 'duration' => 60]]]],
        ], JSON_THROW_ON_ERROR)));
        $planner = new RoutePlanner($http, new ArrayAdapter(), 'https://nominatim.test', 'https://router.test');

        $this->expectExceptionMessage('Le service de cartographie est momentanément indisponible.');
        $planner->route([['latitude' => 30.42, 'longitude' => -9.59], ['latitude' => 31.63, 'longitude' => -8.0]]);
    }

    public function testGeocodeIsCachedAfterTheFirstExplicitLookup(): void
    {
        $calls = 0;
        $http = new MockHttpClient(static function () use (&$calls): MockResponse {
            ++$calls;

            return new MockResponse('[{"lat":"30.42","lon":"-9.59","display_name":"Agadir, Morocco"}]');
        });
        $planner = new RoutePlanner($http, new ArrayAdapter(), 'https://nominatim.test', 'https://router.test');

        self::assertSame($planner->geocode('Agadir')['latitude'], $planner->geocode('agadir')['latitude']);
        self::assertSame(1, $calls);
    }

    public function testInvalidCoordinatesAreRejectedBeforeAProviderCall(): void
    {
        $planner = new RoutePlanner(new MockHttpClient(), new ArrayAdapter(), 'https://nominatim.test', 'https://router.test');

        $this->expectException(\App\Application\Geo\RouteException::class);
        $planner->route([['latitude' => 91, 'longitude' => 0], ['latitude' => 30, 'longitude' => -9]]);
    }
}
