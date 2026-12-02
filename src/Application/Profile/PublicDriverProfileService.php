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
       (SELECT COUNT(*) FROM reviews r WHERE r.recipient_id = u.id AND r.moderation_status = 'visible') AS review_count,
       (SELECT COALESCE(AVG(r.rating), 0) FROM reviews r WHERE r.recipient_id = u.id AND r.moderation_status = 'visible') AS average_rating,
       (SELECT COUNT(*) FROM trips t WHERE t.driver_id = u.id AND t.status = 'completed') AS completed_trip_count,
       (SELECT v.make FROM vehicles v WHERE v.owner_id = u.id ORDER BY v.created_at DESC LIMIT 1) AS vehicle_make,
       (SELECT v.model FROM vehicles v WHERE v.owner_id = u.id ORDER BY v.created_at DESC LIMIT 1) AS vehicle_model,
       (SELECT v.color FROM vehicles v WHERE v.owner_id = u.id ORDER BY v.created_at DESC LIMIT 1) AS vehicle_color
FROM users u
WHERE u.id = ?
SQL, [$driverId]);
        if ($profile === false) {
            return null;
        }

        $profile['reviews'] = $this->connection->fetchAllAssociative(<<<'SQL'
SELECT r.rating, r.comment, r.created_at, author.display_name AS author_name
FROM reviews r JOIN users author ON author.id = r.author_id
WHERE r.recipient_id = ? AND r.moderation_status = 'visible'
ORDER BY r.created_at DESC
LIMIT 6
SQL, [$driverId]);

        return $profile;
    }
}
