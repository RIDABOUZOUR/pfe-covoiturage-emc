<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261201181602 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-15 : réservations d\'une portion de trajet, avec référence et clé d\'idempotence uniques';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE booking (id BIGINT AUTO_INCREMENT NOT NULL, reference VARCHAR(12) NOT NULL, from_position SMALLINT NOT NULL, to_position SMALLINT NOT NULL, seats SMALLINT NOT NULL, total_price_cents INT NOT NULL, status VARCHAR(30) NOT NULL, idempotency_key CHAR(36) NOT NULL, created_at DATETIME NOT NULL, cancelled_at DATETIME DEFAULT NULL, refund_cents INT DEFAULT NULL, trip_id BIGINT NOT NULL, passenger_id BIGINT NOT NULL, from_stop_id BIGINT NOT NULL, to_stop_id BIGINT NOT NULL, INDEX idx_booking_trip_status (trip_id, status), UNIQUE INDEX uniq_booking_reference (reference), UNIQUE INDEX uniq_booking_idempotency_key (idempotency_key), INDEX IDX_E00CEDDEA5BC2E0E (trip_id), INDEX IDX_E00CEDDE4502E565 (passenger_id), INDEX IDX_E00CEDDEBF5CE592 (from_stop_id), INDEX IDX_E00CEDDEB79A3BC8 (to_stop_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE booking ADD CONSTRAINT FK_E00CEDDEA5BC2E0E FOREIGN KEY (trip_id) REFERENCES trip (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE booking ADD CONSTRAINT FK_E00CEDDE4502E565 FOREIGN KEY (passenger_id) REFERENCES `user` (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE booking ADD CONSTRAINT FK_E00CEDDEBF5CE592 FOREIGN KEY (from_stop_id) REFERENCES trip_stop (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE booking ADD CONSTRAINT FK_E00CEDDEB79A3BC8 FOREIGN KEY (to_stop_id) REFERENCES trip_stop (id) ON DELETE RESTRICT');
        // US-16 : 1 à 4 places par réservation ; US-15 : la montée est avant la descente.
        $this->addSql('ALTER TABLE booking ADD CONSTRAINT chk_booking_seats CHECK (seats BETWEEN 1 AND 4)');
        $this->addSql('ALTER TABLE booking ADD CONSTRAINT chk_booking_portion CHECK (from_position < to_position)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE booking DROP CHECK chk_booking_portion');
        $this->addSql('ALTER TABLE booking DROP CHECK chk_booking_seats');
        $this->addSql('ALTER TABLE booking DROP FOREIGN KEY FK_E00CEDDEA5BC2E0E');
        $this->addSql('ALTER TABLE booking DROP FOREIGN KEY FK_E00CEDDE4502E565');
        $this->addSql('ALTER TABLE booking DROP FOREIGN KEY FK_E00CEDDEBF5CE592');
        $this->addSql('ALTER TABLE booking DROP FOREIGN KEY FK_E00CEDDEB79A3BC8');
        $this->addSql('DROP TABLE booking');
    }
}
