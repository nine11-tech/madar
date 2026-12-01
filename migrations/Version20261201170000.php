<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add immutable operational audit events.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
CREATE TABLE audit_events (
    id CHAR(36) NOT NULL,
    actor_id CHAR(36) DEFAULT NULL,
    event_type VARCHAR(80) NOT NULL,
    entity_type VARCHAR(80) NOT NULL,
    entity_id VARCHAR(36) DEFAULT NULL,
    metadata JSON NOT NULL,
    occurred_at DATETIME(6) NOT NULL,
    PRIMARY KEY(id),
    CONSTRAINT fk_audit_actor FOREIGN KEY (actor_id) REFERENCES users (id) ON DELETE SET NULL,
    KEY idx_audit_occurred (occurred_at),
    KEY idx_audit_entity (entity_type, entity_id),
    KEY idx_audit_actor (actor_id, occurred_at)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE audit_events');
    }
}
