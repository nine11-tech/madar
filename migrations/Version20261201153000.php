<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201153000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add owned vehicles and bind published trips to a vehicle.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
CREATE TABLE vehicles (
    id CHAR(36) NOT NULL,
    owner_id CHAR(36) NOT NULL,
    make VARCHAR(80) NOT NULL,
    model VARCHAR(80) NOT NULL,
    color VARCHAR(40) NOT NULL,
    seat_count SMALLINT UNSIGNED NOT NULL,
    created_at DATETIME(6) NOT NULL,
    PRIMARY KEY(id),
    CONSTRAINT chk_vehicles_seats CHECK (seat_count BETWEEN 1 AND 8),
    CONSTRAINT fk_vehicles_owner FOREIGN KEY (owner_id) REFERENCES users (id),
    KEY idx_vehicles_owner (owner_id)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
SQL);
        $this->addSql('ALTER TABLE trips ADD vehicle_id CHAR(36) DEFAULT NULL AFTER driver_id');
        $this->addSql('ALTER TABLE trips ADD CONSTRAINT fk_trips_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles (id)');
        $this->addSql('ALTER TABLE trips ADD KEY idx_trips_vehicle (vehicle_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE trips DROP FOREIGN KEY fk_trips_vehicle');
        $this->addSql('ALTER TABLE trips DROP KEY idx_trips_vehicle');
        $this->addSql('ALTER TABLE trips DROP vehicle_id');
        $this->addSql('DROP TABLE vehicles');
    }
}
