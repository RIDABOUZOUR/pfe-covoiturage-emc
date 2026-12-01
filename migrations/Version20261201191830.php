<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201191830 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'US-24, US-25 : avis après un trajet effectué, un par réservation et par sens';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE review (id BIGINT AUTO_INCREMENT NOT NULL, direction VARCHAR(20) NOT NULL, rating SMALLINT NOT NULL, comment LONGTEXT DEFAULT NULL, created_at DATETIME NOT NULL, booking_id BIGINT NOT NULL, author_id BIGINT NOT NULL, target_id BIGINT NOT NULL, INDEX idx_review_target_direction (target_id, direction, created_at), UNIQUE INDEX uniq_review_booking_direction (booking_id, direction), INDEX IDX_794381C63301C60 (booking_id), INDEX IDX_794381C6F675F31B (author_id), INDEX IDX_794381C6158E0B66 (target_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE review ADD CONSTRAINT FK_794381C63301C60 FOREIGN KEY (booking_id) REFERENCES booking (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE review ADD CONSTRAINT FK_794381C6F675F31B FOREIGN KEY (author_id) REFERENCES `user` (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE review ADD CONSTRAINT FK_794381C6158E0B66 FOREIGN KEY (target_id) REFERENCES `user` (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE review ADD CONSTRAINT chk_review_rating CHECK (rating BETWEEN 1 AND 5)');
        $this->addSql('ALTER TABLE review ADD CONSTRAINT chk_review_author_target CHECK (author_id <> target_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE review DROP CHECK chk_review_author_target');
        $this->addSql('ALTER TABLE review DROP CHECK chk_review_rating');
        $this->addSql('ALTER TABLE review DROP FOREIGN KEY FK_794381C63301C60');
        $this->addSql('ALTER TABLE review DROP FOREIGN KEY FK_794381C6F675F31B');
        $this->addSql('ALTER TABLE review DROP FOREIGN KEY FK_794381C6158E0B66');
        $this->addSql('DROP TABLE review');
    }
}
