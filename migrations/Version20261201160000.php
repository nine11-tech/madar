<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add immutable participant reviews with one review per relationship.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
CREATE TABLE reviews (
    id CHAR(36) NOT NULL,
    trip_id CHAR(36) NOT NULL,
    author_id CHAR(36) NOT NULL,
    recipient_id CHAR(36) NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    comment VARCHAR(1000) NOT NULL,
    created_at DATETIME(6) NOT NULL,
    PRIMARY KEY(id),
    UNIQUE KEY uniq_review_relationship (trip_id, author_id, recipient_id),
    CONSTRAINT chk_reviews_rating CHECK (rating BETWEEN 1 AND 5),
    CONSTRAINT chk_reviews_different_people CHECK (author_id <> recipient_id),
    CONSTRAINT fk_reviews_trip FOREIGN KEY (trip_id) REFERENCES trips (id),
    CONSTRAINT fk_reviews_author FOREIGN KEY (author_id) REFERENCES users (id),
    CONSTRAINT fk_reviews_recipient FOREIGN KEY (recipient_id) REFERENCES users (id),
    KEY idx_reviews_recipient (recipient_id, created_at)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE reviews');
    }
}
