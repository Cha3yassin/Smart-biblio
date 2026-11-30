<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261130184823 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE demande_emprunt (id INT AUTO_INCREMENT NOT NULL, statut VARCHAR(12) NOT NULL, message VARCHAR(500) DEFAULT NULL, motif_refus VARCHAR(255) DEFAULT NULL, cree_le DATETIME NOT NULL, traite_le DATETIME DEFAULT NULL, reponse_vue TINYINT DEFAULT 1 NOT NULL, adherent_id INT NOT NULL, livre_id INT NOT NULL, traite_par_id INT DEFAULT NULL, emprunt_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_6B7CA78AE7FEF94 (emprunt_id), INDEX IDX_6B7CA78E564F0BFAF820231 (statut, cree_le), INDEX IDX_6B7CA7825F06C53 (adherent_id), INDEX IDX_6B7CA7837D925CB (livre_id), INDEX IDX_6B7CA78167FABE8 (traite_par_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE demande_emprunt ADD CONSTRAINT FK_6B7CA7825F06C53 FOREIGN KEY (adherent_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE demande_emprunt ADD CONSTRAINT FK_6B7CA7837D925CB FOREIGN KEY (livre_id) REFERENCES livre (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE demande_emprunt ADD CONSTRAINT FK_6B7CA78167FABE8 FOREIGN KEY (traite_par_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE demande_emprunt ADD CONSTRAINT FK_6B7CA78AE7FEF94 FOREIGN KEY (emprunt_id) REFERENCES emprunt (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE notification ADD demande_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE notification ADD CONSTRAINT FK_BF5476CA80E95E18 FOREIGN KEY (demande_id) REFERENCES demande_emprunt (id) ON DELETE CASCADE');
        $this->addSql('CREATE INDEX IDX_BF5476CA80E95E18 ON notification (demande_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE demande_emprunt DROP FOREIGN KEY FK_6B7CA7825F06C53');
        $this->addSql('ALTER TABLE demande_emprunt DROP FOREIGN KEY FK_6B7CA7837D925CB');
        $this->addSql('ALTER TABLE demande_emprunt DROP FOREIGN KEY FK_6B7CA78167FABE8');
        $this->addSql('ALTER TABLE demande_emprunt DROP FOREIGN KEY FK_6B7CA78AE7FEF94');
        $this->addSql('DROP TABLE demande_emprunt');
        $this->addSql('ALTER TABLE notification DROP FOREIGN KEY FK_BF5476CA80E95E18');
        $this->addSql('DROP INDEX IDX_BF5476CA80E95E18 ON notification');
        $this->addSql('ALTER TABLE notification DROP demande_id');
    }
}
