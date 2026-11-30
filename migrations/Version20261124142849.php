<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261124142849 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE agent_decision (id INT AUTO_INCREMENT NOT NULL, niveau VARCHAR(20) NOT NULL, jours_de_retard INT NOT NULL, action_proposee VARCHAR(20) DEFAULT NULL, action VARCHAR(20) NOT NULL, justification LONGTEXT NOT NULL, message LONGTEXT DEFAULT NULL, source VARCHAR(10) NOT NULL, corrections JSON NOT NULL, envoi VARCHAR(10) NOT NULL, canal VARCHAR(20) DEFAULT NULL, duree_ms INT NOT NULL, cree_le DATETIME NOT NULL, run_id INT NOT NULL, emprunt_id INT NOT NULL, adherent_id INT NOT NULL, INDEX IDX_B27DA7DCAE7FEF944BDFF36B (emprunt_id, niveau), INDEX IDX_B27DA7DC84E3FEC4 (run_id), INDEX IDX_B27DA7DCAE7FEF94 (emprunt_id), INDEX IDX_B27DA7DC25F06C53 (adherent_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE agent_run (id INT AUTO_INCREMENT NOT NULL, declencheur VARCHAR(20) NOT NULL, simulation TINYINT NOT NULL, statut VARCHAR(20) NOT NULL, modele VARCHAR(100) DEFAULT NULL, cree_le DATETIME NOT NULL, debut DATETIME DEFAULT NULL, fin DATETIME DEFAULT NULL, nb_candidats INT NOT NULL, journal JSON NOT NULL, erreur LONGTEXT DEFAULT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE agent_decision ADD CONSTRAINT FK_B27DA7DC84E3FEC4 FOREIGN KEY (run_id) REFERENCES agent_run (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE agent_decision ADD CONSTRAINT FK_B27DA7DCAE7FEF94 FOREIGN KEY (emprunt_id) REFERENCES emprunt (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE agent_decision ADD CONSTRAINT FK_B27DA7DC25F06C53 FOREIGN KEY (adherent_id) REFERENCES user (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE agent_decision DROP FOREIGN KEY FK_B27DA7DC84E3FEC4');
        $this->addSql('ALTER TABLE agent_decision DROP FOREIGN KEY FK_B27DA7DCAE7FEF94');
        $this->addSql('ALTER TABLE agent_decision DROP FOREIGN KEY FK_B27DA7DC25F06C53');
        $this->addSql('DROP TABLE agent_decision');
        $this->addSql('DROP TABLE agent_run');
    }
}
