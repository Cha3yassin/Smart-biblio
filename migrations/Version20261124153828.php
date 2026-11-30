<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261124153828 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE agent_memory (id INT AUTO_INCREMENT NOT NULL, type VARCHAR(20) NOT NULL, contenu VARCHAR(300) NOT NULL, source VARCHAR(10) NOT NULL, cree_le DATETIME NOT NULL, adherent_id INT NOT NULL, INDEX IDX_B48A631325F06C53AF820231 (adherent_id, cree_le), INDEX IDX_B48A631325F06C53 (adherent_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE agent_suivi (id INT AUTO_INCREMENT NOT NULL, prevu_le DATE NOT NULL, raison VARCHAR(255) NOT NULL, source VARCHAR(10) NOT NULL, traite TINYINT NOT NULL, cree_le DATETIME NOT NULL, emprunt_id INT NOT NULL, decision_id INT DEFAULT NULL, INDEX IDX_1712E2F7AE7FEF9410741437 (emprunt_id, traite), INDEX IDX_1712E2F7AE7FEF94 (emprunt_id), INDEX IDX_1712E2F7BDEE7539 (decision_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE conversation_message (id INT AUTO_INCREMENT NOT NULL, auteur VARCHAR(10) NOT NULL, contenu LONGTEXT NOT NULL, outils JSON NOT NULL, source VARCHAR(10) DEFAULT NULL, duree_ms INT NOT NULL, cree_le DATETIME NOT NULL, adherent_id INT NOT NULL, INDEX IDX_2DEB3E7525F06C53AF820231 (adherent_id, cree_le), INDEX IDX_2DEB3E7525F06C53 (adherent_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE agent_memory ADD CONSTRAINT FK_B48A631325F06C53 FOREIGN KEY (adherent_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE agent_suivi ADD CONSTRAINT FK_1712E2F7AE7FEF94 FOREIGN KEY (emprunt_id) REFERENCES emprunt (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE agent_suivi ADD CONSTRAINT FK_1712E2F7BDEE7539 FOREIGN KEY (decision_id) REFERENCES agent_decision (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE conversation_message ADD CONSTRAINT FK_2DEB3E7525F06C53 FOREIGN KEY (adherent_id) REFERENCES user (id) ON DELETE CASCADE');
        // Les exécutions existantes reçoivent un plan vide avant de rendre la colonne obligatoire.
        $this->addSql('ALTER TABLE agent_run ADD plan JSON DEFAULT NULL');
        $this->addSql("UPDATE agent_run SET plan = '[]'");
        $this->addSql('ALTER TABLE agent_run MODIFY plan JSON NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE agent_memory DROP FOREIGN KEY FK_B48A631325F06C53');
        $this->addSql('ALTER TABLE agent_suivi DROP FOREIGN KEY FK_1712E2F7AE7FEF94');
        $this->addSql('ALTER TABLE agent_suivi DROP FOREIGN KEY FK_1712E2F7BDEE7539');
        $this->addSql('ALTER TABLE conversation_message DROP FOREIGN KEY FK_2DEB3E7525F06C53');
        $this->addSql('DROP TABLE agent_memory');
        $this->addSql('DROP TABLE agent_suivi');
        $this->addSql('DROP TABLE conversation_message');
        $this->addSql('ALTER TABLE agent_run DROP plan');
    }
}
