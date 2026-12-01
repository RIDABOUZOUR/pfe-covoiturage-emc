<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201072251 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-08 : trajets, étapes et tronçons';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE trip (id BIGINT AUTO_INCREMENT NOT NULL, status VARCHAR(20) NOT NULL, total_seats SMALLINT NOT NULL, departure_at DATETIME NOT NULL, distance_m INT DEFAULT NULL, duration_s INT DEFAULT NULL, route_geometry LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, driver_id BIGINT NOT NULL, vehicle_id BIGINT NOT NULL, INDEX idx_trip_status_departure (status, departure_at), INDEX IDX_7656F53BC3423909 (driver_id), INDEX IDX_7656F53B545317D1 (vehicle_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE trip_segment (id BIGINT AUTO_INCREMENT NOT NULL, position SMALLINT NOT NULL, distance_m INT DEFAULT NULL, price_cents INT NOT NULL, capacity SMALLINT NOT NULL, seats_booked SMALLINT DEFAULT 0 NOT NULL, trip_id BIGINT NOT NULL, from_stop_id BIGINT NOT NULL, to_stop_id BIGINT NOT NULL, UNIQUE INDEX uniq_trip_segment_position (trip_id, position), INDEX IDX_2E6DB0C8A5BC2E0E (trip_id), INDEX IDX_2E6DB0C8BF5CE592 (from_stop_id), INDEX IDX_2E6DB0C8B79A3BC8 (to_stop_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE trip_stop (id BIGINT AUTO_INCREMENT NOT NULL, position SMALLINT NOT NULL, arrival_at DATETIME NOT NULL, departure_at DATETIME NOT NULL, trip_id BIGINT NOT NULL, city_id INT NOT NULL, UNIQUE INDEX uniq_trip_stop_position (trip_id, position), UNIQUE INDEX uniq_trip_stop_city (trip_id, city_id), INDEX IDX_926E85DDA5BC2E0E (trip_id), INDEX IDX_926E85DD8BAC62AF (city_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE trip ADD CONSTRAINT FK_7656F53BC3423909 FOREIGN KEY (driver_id) REFERENCES `user` (id)');
        $this->addSql('ALTER TABLE trip ADD CONSTRAINT FK_7656F53B545317D1 FOREIGN KEY (vehicle_id) REFERENCES vehicle (id)');
        $this->addSql('ALTER TABLE trip_segment ADD CONSTRAINT FK_2E6DB0C8A5BC2E0E FOREIGN KEY (trip_id) REFERENCES trip (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE trip_segment ADD CONSTRAINT FK_2E6DB0C8BF5CE592 FOREIGN KEY (from_stop_id) REFERENCES trip_stop (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE trip_segment ADD CONSTRAINT FK_2E6DB0C8B79A3BC8 FOREIGN KEY (to_stop_id) REFERENCES trip_stop (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE trip_stop ADD CONSTRAINT FK_926E85DDA5BC2E0E FOREIGN KEY (trip_id) REFERENCES trip (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE trip_stop ADD CONSTRAINT FK_926E85DD8BAC62AF FOREIGN KEY (city_id) REFERENCES city (id) ON DELETE RESTRICT');
        // Derniers filets de sécurité si la validation applicative est contournée.
        $this->addSql('ALTER TABLE trip ADD CONSTRAINT chk_trip_seats CHECK (total_seats BETWEEN 1 AND 8)');
        $this->addSql('ALTER TABLE trip_stop ADD CONSTRAINT chk_trip_stop_times CHECK (arrival_at <= departure_at)');
        $this->addSql('ALTER TABLE trip_segment ADD CONSTRAINT chk_segment_price CHECK (price_cents > 0)');
        $this->addSql('ALTER TABLE trip_segment ADD CONSTRAINT chk_segment_capacity CHECK (capacity BETWEEN 1 AND 8)');
        // Aucune place vendue deux fois (US-18) : jamais plus de places réservées que de places offertes.
        $this->addSql('ALTER TABLE trip_segment ADD CONSTRAINT chk_segment_seats CHECK (seats_booked BETWEEN 0 AND capacity)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE trip_segment DROP CHECK chk_segment_seats');
        $this->addSql('ALTER TABLE trip_segment DROP CHECK chk_segment_capacity');
        $this->addSql('ALTER TABLE trip_segment DROP CHECK chk_segment_price');
        $this->addSql('ALTER TABLE trip_stop DROP CHECK chk_trip_stop_times');
        $this->addSql('ALTER TABLE trip DROP CHECK chk_trip_seats');
        $this->addSql('ALTER TABLE trip DROP FOREIGN KEY FK_7656F53BC3423909');
        $this->addSql('ALTER TABLE trip DROP FOREIGN KEY FK_7656F53B545317D1');
        $this->addSql('ALTER TABLE trip_segment DROP FOREIGN KEY FK_2E6DB0C8A5BC2E0E');
        $this->addSql('ALTER TABLE trip_segment DROP FOREIGN KEY FK_2E6DB0C8BF5CE592');
        $this->addSql('ALTER TABLE trip_segment DROP FOREIGN KEY FK_2E6DB0C8B79A3BC8');
        $this->addSql('ALTER TABLE trip_stop DROP FOREIGN KEY FK_926E85DDA5BC2E0E');
        $this->addSql('ALTER TABLE trip_stop DROP FOREIGN KEY FK_926E85DD8BAC62AF');
        $this->addSql('DROP TABLE trip');
        $this->addSql('DROP TABLE trip_segment');
        $this->addSql('DROP TABLE trip_stop');
    }
}
