<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261201183805 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-17 : paiements simulés (débits et remboursements), repris pour les réservations existantes';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE payment (id BIGINT AUTO_INCREMENT NOT NULL, type VARCHAR(20) NOT NULL, amount_cents INT NOT NULL, provider_ref VARCHAR(60) NOT NULL, card_last4 CHAR(4) DEFAULT NULL, created_at DATETIME NOT NULL, booking_id BIGINT NOT NULL, INDEX idx_payment_booking_type (booking_id, type), INDEX IDX_6D28840D3301C60 (booking_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE payment ADD CONSTRAINT FK_6D28840D3301C60 FOREIGN KEY (booking_id) REFERENCES booking (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE payment ADD CONSTRAINT chk_payment_amount CHECK (amount_cents > 0)');

        // Réservations antérieures au paiement : un débit, et un remboursement si elles ont été remboursées.
        $this->addSql("INSERT INTO payment (booking_id, type, amount_cents, provider_ref, card_last4, created_at) SELECT id, 'charge', total_price_cents, 'SIM-ANTERIEUR', NULL, created_at FROM booking");
        $this->addSql("INSERT INTO payment (booking_id, type, amount_cents, provider_ref, card_last4, created_at) SELECT id, 'refund', refund_cents, 'SIM-ANTERIEUR', NULL, cancelled_at FROM booking WHERE refund_cents > 0 AND cancelled_at IS NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE payment DROP CHECK chk_payment_amount');
        $this->addSql('ALTER TABLE payment DROP FOREIGN KEY FK_6D28840D3301C60');
        $this->addSql('DROP TABLE payment');
    }
}
