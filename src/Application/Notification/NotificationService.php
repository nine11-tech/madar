<?php

declare(strict_types=1);

namespace App\Application\Notification;

use App\Shared\IdGenerator;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;

final class NotificationService
{
    public function __construct(private readonly Connection $connection) {}

    public function create(string $userId, string $type, string $title, string $body): void
    {
        $this->connection->insert('notifications', [
            'id' => IdGenerator::uuid(),
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'created_at' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),
        ]);
    }

    /** @return list<array<string, mixed>> */
    public function list(string $userId): array
    {
        return $this->connection->fetchAllAssociative('SELECT id, type, title, body, read_at, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 50', [$userId]);
    }

    public function markRead(string $userId, string $notificationId): bool
    {
        return 0 < $this->connection->executeStatement('UPDATE notifications SET read_at = UTC_TIMESTAMP(6) WHERE id = ? AND user_id = ? AND read_at IS NULL', [$notificationId, $userId]);
    }
}
