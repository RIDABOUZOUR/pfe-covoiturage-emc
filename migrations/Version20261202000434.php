<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261202000434 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-32 : factures et avoirs du passager, numérotation par série et par année';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE invoice (id INT AUTO_INCREMENT NOT NULL, number VARCHAR(20) NOT NULL, type VARCHAR(20) NOT NULL, amount_cents INT NOT NULL, issued_at DATETIME NOT NULL, snapshot JSON NOT NULL, payment_id BIGINT NOT NULL, recipient_id BIGINT NOT NULL, UNIQUE INDEX UNIQ_9065174496901F54 (number), UNIQUE INDEX UNIQ_906517444C3A3BB (payment_id), INDEX IDX_90651744E92F8F78 (recipient_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE invoice_sequence (series VARCHAR(2) NOT NULL, year INT NOT NULL, last_number INT NOT NULL, PRIMARY KEY (series, year)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE invoice ADD CONSTRAINT FK_906517444C3A3BB FOREIGN KEY (payment_id) REFERENCES payment (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE invoice ADD CONSTRAINT FK_90651744E92F8F78 FOREIGN KEY (recipient_id) REFERENCES `user` (id) ON DELETE RESTRICT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE invoice DROP FOREIGN KEY FK_906517444C3A3BB');
        $this->addSql('ALTER TABLE invoice DROP FOREIGN KEY FK_90651744E92F8F78');
        $this->addSql('DROP TABLE invoice');
        $this->addSql('DROP TABLE invoice_sequence');
    }
}
