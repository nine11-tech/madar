<?php

declare(strict_types=1);

namespace App\Application\Audit;

use App\Shared\IdGenerator;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;

final class AuditEventLogger
{
    public function __construct(private readonly Connection $connection) {}

    /** @param array<string, scalar|null> $metadata */
    public function record(?string $actorId, string $eventType, string $entityType, ?string $entityId, array $metadata = []): void
    {
        $this->connection->insert('audit_events', [
            'id' => IdGenerator::uuid(),
            'actor_id' => $actorId,
            'event_type' => $eventType,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
            'occurred_at' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),
        ]);
    }
}
