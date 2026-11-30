<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130212409 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-03 : table vehicle (immatriculation unique, 1 à 8 places)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE vehicle (id BIGINT AUTO_INCREMENT NOT NULL, brand VARCHAR(60) NOT NULL, model VARCHAR(60) NOT NULL, color VARCHAR(30) NOT NULL, plate VARCHAR(20) NOT NULL, seats SMALLINT NOT NULL, owner_id BIGINT NOT NULL, UNIQUE INDEX uniq_vehicle_plate (plate), INDEX IDX_1B80E4867E3C61F9 (owner_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE vehicle ADD CONSTRAINT FK_1B80E4867E3C61F9 FOREIGN KEY (owner_id) REFERENCES `user` (id)');
        // Dernier filet de sécurité si la validation applicative est contournée (US-07 : 1 à 8 places).
        $this->addSql('ALTER TABLE vehicle ADD CONSTRAINT chk_vehicle_seats CHECK (seats BETWEEN 1 AND 8)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE vehicle DROP CHECK chk_vehicle_seats');
        $this->addSql('ALTER TABLE vehicle DROP FOREIGN KEY FK_1B80E4867E3C61F9');
        $this->addSql('DROP TABLE vehicle');
    }
}
