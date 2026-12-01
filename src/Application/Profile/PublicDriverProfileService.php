<?php

declare(strict_types=1);

namespace App\Application\Profile;

use Doctrine\DBAL\Connection;

final class PublicDriverProfileService
{
    public function __construct(private readonly Connection $connection) {}

    /** @return array<string, mixed>|null */
    public function find(string $driverId): ?array
    {
        if (!preg_match('/^[A-Za-z0-9-]{1,36}$/', $driverId)) {
            return null;
        }
        $profile = $this->connection->fetchAssociative(<<<'SQL'
SELECT u.id, u.display_name,
       COUNT(DISTINCT r.id) AS review_count,
       COALESCE(AVG(r.rating), 0) AS average_rating,
       COUNT(DISTINCT CASE WHEN t.status = 'completed' THEN t.id END) AS completed_trip_count,
       MAX(v.make) AS vehicle_make, MAX(v.model) AS vehicle_model, MAX(v.color) AS vehicle_color
FROM users u
LEFT JOIN reviews r ON r.recipient_id = u.id
LEFT JOIN trips t ON t.driver_id = u.id
LEFT JOIN vehicles v ON v.owner_id = u.id
WHERE u.id = ?
GROUP BY u.id, u.display_name
SQL, [$driverId]);
        if ($profile === false) {
            return null;
        }

        $profile['reviews'] = $this->connection->fetchAllAssociative(<<<'SQL'
SELECT r.rating, r.comment, r.created_at, author.display_name AS author_name
FROM reviews r JOIN users author ON author.id = r.author_id
WHERE r.recipient_id = ?
ORDER BY r.created_at DESC
LIMIT 6
SQL, [$driverId]);

        return $profile;
    }
}
