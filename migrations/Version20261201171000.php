<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201171000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add city meeting points and optional trip stop references.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
CREATE TABLE meeting_points (
    id CHAR(36) NOT NULL,
    city_id CHAR(36) NOT NULL,
    label VARCHAR(120) NOT NULL,
    address VARCHAR(255) NOT NULL,
    latitude DECIMAL(9,6) NOT NULL,
    longitude DECIMAL(9,6) NOT NULL,
    created_at DATETIME(6) NOT NULL,
    PRIMARY KEY(id),
    UNIQUE KEY uniq_meeting_point_city_label (city_id, label),
    CONSTRAINT fk_meeting_points_city FOREIGN KEY (city_id) REFERENCES cities (id),
    KEY idx_meeting_points_city (city_id)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
SQL);
        $this->addSql('ALTER TABLE trip_stops ADD meeting_point_id CHAR(36) DEFAULT NULL AFTER city_id');
        $this->addSql('ALTER TABLE trip_stops ADD CONSTRAINT fk_trip_stops_meeting_point FOREIGN KEY (meeting_point_id) REFERENCES meeting_points (id)');
        $this->addSql('ALTER TABLE trip_stops ADD KEY idx_trip_stops_meeting_point (meeting_point_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE trip_stops DROP FOREIGN KEY fk_trip_stops_meeting_point');
        $this->addSql('ALTER TABLE trip_stops DROP KEY idx_trip_stops_meeting_point');
        $this->addSql('ALTER TABLE trip_stops DROP meeting_point_id');
        $this->addSql('DROP TABLE meeting_points');
    }
}
