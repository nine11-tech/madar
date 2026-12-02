<?php

declare(strict_types=1);

namespace App\Application\Geo;

use Doctrine\DBAL\Connection;

final class WaypointResolver
{
    public function __construct(private readonly Connection $connection) {}

    /** @param array<string, mixed> $waypoint
     * @return array{latitude: float, longitude: float}
     */
    public function resolve(array $waypoint): array
    {
        $slug = $waypoint['city_slug'] ?? null;
        if (!is_string($slug) || !preg_match('/^[a-z0-9-]{1,80}$/', $slug)) {
            throw RouteException::invalid('Ville invalide.');
        }
        $city = $this->connection->fetchAssociative('SELECT id, latitude, longitude FROM cities WHERE slug = ?', [$slug]);
        if ($city === false) {
            throw RouteException::invalid('Ville inconnue.');
        }
        $coordinates = ['latitude' => (float) $city['latitude'], 'longitude' => (float) $city['longitude']];
        $meetingPointId = $waypoint['meeting_point_id'] ?? '';
        if (!is_string($meetingPointId)) {
            throw RouteException::invalid('Point de rencontre invalide.');
        }
        if ($meetingPointId !== '') {
            $point = $this->connection->fetchAssociative('SELECT latitude, longitude FROM meeting_points WHERE id = ? AND city_id = ?', [$meetingPointId, $city['id']]);
            if ($point === false) {
                throw RouteException::invalid('Point de rencontre inconnu pour cette ville.');
            }
            $coordinates = ['latitude' => (float) $point['latitude'], 'longitude' => (float) $point['longitude']];
        } elseif (($waypoint['geocoded_location'] ?? null) !== null) {
            $location = $waypoint['geocoded_location'];
            if (!is_array($location) || !isset($location['latitude'], $location['longitude'], $location['label'])
                || !is_numeric($location['latitude']) || !is_numeric($location['longitude'])
                || !is_string($location['label']) || trim($location['label']) === '' || mb_strlen($location['label']) > 255) {
                throw RouteException::invalid('Lieu géographique invalide.');
            }
            $coordinates = ['latitude' => (float) $location['latitude'], 'longitude' => (float) $location['longitude']];
        }
        if (!is_finite($coordinates['latitude']) || !is_finite($coordinates['longitude'])
            || $coordinates['latitude'] < 20 || $coordinates['latitude'] > 36.5
            || $coordinates['longitude'] < -18.5 || $coordinates['longitude'] > -0.5) {
            throw RouteException::invalid('Coordonnées hors du Maroc.');
        }
        $latDelta = deg2rad($coordinates['latitude'] - (float) $city['latitude']);
        $lonDelta = deg2rad($coordinates['longitude'] - (float) $city['longitude']);
        $a = sin($latDelta / 2) ** 2 + cos(deg2rad((float) $city['latitude'])) * cos(deg2rad($coordinates['latitude'])) * sin($lonDelta / 2) ** 2;
        if (12742 * asin(min(1.0, sqrt($a))) > 75) {
            throw RouteException::invalid('Le point choisi doit se trouver près de la ville sélectionnée.');
        }

        return $coordinates;
    }

    /** @return list<array{latitude: float, longitude: float}> */
    public function forTrip(string $tripId): array
    {
        $rows = $this->connection->fetchAllAssociative('SELECT COALESCE(mp.latitude, c.latitude) AS latitude, COALESCE(mp.longitude, c.longitude) AS longitude FROM trip_stops s JOIN cities c ON c.id = s.city_id LEFT JOIN meeting_points mp ON mp.id = s.meeting_point_id WHERE s.trip_id = ? ORDER BY s.position', [$tripId]);
        if (count($rows) < 2 || count($rows) > 10) {
            throw RouteException::invalid('Trajet inconnu ou incomplet.');
        }

        return array_map(static fn (array $row): array => ['latitude' => (float) $row['latitude'], 'longitude' => (float) $row['longitude']], $rows);
    }
}
