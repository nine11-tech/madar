<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261202210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Preserve moderated reviews while excluding them from public ratings.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE reviews ADD moderation_status VARCHAR(20) NOT NULL DEFAULT 'visible'");
        $this->addSql("ALTER TABLE reviews ADD CONSTRAINT chk_reviews_moderation_status CHECK (moderation_status IN ('visible', 'moderated'))");
        $this->addSql('CREATE INDEX idx_reviews_recipient_status ON reviews (recipient_id, moderation_status, created_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_reviews_recipient_status ON reviews');
        $this->addSql('ALTER TABLE reviews DROP CHECK chk_reviews_moderation_status');
        $this->addSql('ALTER TABLE reviews DROP COLUMN moderation_status');
    }
}
