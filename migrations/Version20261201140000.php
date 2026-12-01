<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create MADAR identity, trip, segment inventory, booking and payment tables.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
CREATE TABLE users (
    id CHAR(36) NOT NULL,
    email VARCHAR(180) NOT NULL,
    display_name VARCHAR(120) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    roles JSON NOT NULL,
    created_at DATETIME(6) NOT NULL,
    PRIMARY KEY(id),
    UNIQUE KEY uniq_users_email (email)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE cities (
    id CHAR(36) NOT NULL,
    name VARCHAR(120) NOT NULL,
    slug VARCHAR(140) NOT NULL,
    latitude DECIMAL(9,6) NOT NULL,
    longitude DECIMAL(9,6) NOT NULL,
    PRIMARY KEY(id),
    UNIQUE KEY uniq_cities_slug (slug)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE trips (
    id CHAR(36) NOT NULL,
    driver_id CHAR(36) NOT NULL,
    status VARCHAR(20) NOT NULL,
    departure_at DATETIME(6) NOT NULL,
    created_at DATETIME(6) NOT NULL,
    PRIMARY KEY(id),
    CONSTRAINT chk_trips_status CHECK (status IN ('scheduled', 'cancelled', 'completed')),
    CONSTRAINT fk_trips_driver FOREIGN KEY (driver_id) REFERENCES users (id),
    KEY idx_trips_search (status, departure_at),
    KEY idx_trips_driver (driver_id)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE trip_stops (
    id CHAR(36) NOT NULL,
    trip_id CHAR(36) NOT NULL,
    city_id CHAR(36) NOT NULL,
    position SMALLINT UNSIGNED NOT NULL,
    arrival_at DATETIME(6) NOT NULL,
    departure_at DATETIME(6) NOT NULL,
    PRIMARY KEY(id),
    UNIQUE KEY uniq_trip_stop_position (trip_id, position),
    CONSTRAINT fk_trip_stops_trip FOREIGN KEY (trip_id) REFERENCES trips (id),
    CONSTRAINT fk_trip_stops_city FOREIGN KEY (city_id) REFERENCES cities (id)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE trip_segments (
    id CHAR(36) NOT NULL,
    trip_id CHAR(36) NOT NULL,
    origin_stop_id CHAR(36) NOT NULL,
    destination_stop_id CHAR(36) NOT NULL,
    sequence_no SMALLINT UNSIGNED NOT NULL,
    capacity SMALLINT UNSIGNED NOT NULL,
    price_minor_units INT UNSIGNED NOT NULL,
    PRIMARY KEY(id),
    UNIQUE KEY uniq_trip_segment_sequence (trip_id, sequence_no),
    CONSTRAINT chk_trip_segments_capacity CHECK (capacity > 0),
    CONSTRAINT fk_trip_segments_trip FOREIGN KEY (trip_id) REFERENCES trips (id),
    CONSTRAINT fk_trip_segments_origin FOREIGN KEY (origin_stop_id) REFERENCES trip_stops (id),
    CONSTRAINT fk_trip_segments_destination FOREIGN KEY (destination_stop_id) REFERENCES trip_stops (id),
    KEY idx_trip_segments_trip (trip_id, sequence_no)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE bookings (
    id CHAR(36) NOT NULL,
    trip_id CHAR(36) NOT NULL,
    passenger_id CHAR(36) NOT NULL,
    origin_position SMALLINT UNSIGNED NOT NULL,
    destination_position SMALLINT UNSIGNED NOT NULL,
    quantity SMALLINT UNSIGNED NOT NULL,
    total_minor_units INT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL,
    created_at DATETIME(6) NOT NULL,
    cancelled_at DATETIME(6) DEFAULT NULL,
    PRIMARY KEY(id),
    CONSTRAINT chk_bookings_status CHECK (status IN ('confirmed', 'cancelled', 'completed')),
    CONSTRAINT chk_bookings_quantity CHECK (quantity > 0),
    CONSTRAINT chk_bookings_interval CHECK (destination_position > origin_position),
    CONSTRAINT fk_bookings_trip FOREIGN KEY (trip_id) REFERENCES trips (id),
    CONSTRAINT fk_bookings_passenger FOREIGN KEY (passenger_id) REFERENCES users (id),
    KEY idx_bookings_trip_status (trip_id, status),
    KEY idx_bookings_passenger_status (passenger_id, status)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE booking_segments (
    booking_id CHAR(36) NOT NULL,
    segment_id CHAR(36) NOT NULL,
    quantity SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY(booking_id, segment_id),
    CONSTRAINT chk_booking_segments_quantity CHECK (quantity > 0),
    CONSTRAINT fk_booking_segments_booking FOREIGN KEY (booking_id) REFERENCES bookings (id),
    CONSTRAINT fk_booking_segments_segment FOREIGN KEY (segment_id) REFERENCES trip_segments (id),
    KEY idx_booking_segments_segment (segment_id, booking_id)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE simulated_payments (
    id CHAR(36) NOT NULL,
    booking_id CHAR(36) NOT NULL,
    amount_minor_units INT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL,
    created_at DATETIME(6) NOT NULL,
    PRIMARY KEY(id),
    UNIQUE KEY uniq_payment_booking (booking_id),
    CONSTRAINT chk_payments_status CHECK (status IN ('succeeded', 'refunded')),
    CONSTRAINT fk_payments_booking FOREIGN KEY (booking_id) REFERENCES bookings (id)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
SQL);
        $this->addSql(<<<'SQL'
CREATE TABLE idempotency_records (
    id CHAR(36) NOT NULL,
    user_id CHAR(36) NOT NULL,
    operation VARCHAR(60) NOT NULL,
    idempotency_key VARCHAR(120) NOT NULL,
    request_hash CHAR(64) NOT NULL,
    response_booking_id CHAR(36) DEFAULT NULL,
    created_at DATETIME(6) NOT NULL,
    PRIMARY KEY(id),
    UNIQUE KEY uniq_idempotency_request (user_id, operation, idempotency_key),
    CONSTRAINT fk_idempotency_user FOREIGN KEY (user_id) REFERENCES users (id),
    CONSTRAINT fk_idempotency_booking FOREIGN KEY (response_booking_id) REFERENCES bookings (id)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
SQL);
    }

    public function down(Schema $schema): void
    {
        foreach (['idempotency_records', 'simulated_payments', 'booking_segments', 'bookings', 'trip_segments', 'trip_stops', 'trips', 'cities', 'users'] as $table) {
            $this->addSql('DROP TABLE '.$table);
        }
    }
}
