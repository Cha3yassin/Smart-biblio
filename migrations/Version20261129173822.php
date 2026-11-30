<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261129173822 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "Notifications du bibliothécaire (retards graves signalés par l'IA).";
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE notification (id INT AUTO_INCREMENT NOT NULL, type VARCHAR(20) NOT NULL, titre VARCHAR(150) NOT NULL, texte LONGTEXT NOT NULL, cree_le DATETIME NOT NULL, lue_le DATETIME DEFAULT NULL, emprunt_id INT DEFAULT NULL, decision_id INT DEFAULT NULL, INDEX IDX_BF5476CA604EDEFD (lue_le), INDEX IDX_BF5476CAAE7FEF94 (emprunt_id), INDEX IDX_BF5476CABDEE7539 (decision_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE notification ADD CONSTRAINT FK_BF5476CAAE7FEF94 FOREIGN KEY (emprunt_id) REFERENCES emprunt (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE notification ADD CONSTRAINT FK_BF5476CABDEE7539 FOREIGN KEY (decision_id) REFERENCES agent_decision (id) ON DELETE SET NULL');

        // Reprise : une notification pour chaque retard grave déjà signalé par l'IA dont le livre n'est pas rendu
        // (le dernier signalement par emprunt).
        $this->addSql(<<<'SQL'
            INSERT INTO notification (type, titre, texte, cree_le, lue_le, emprunt_id, decision_id)
            SELECT 'escalade', 'Retard grave signalé par l''IA',
                   CONCAT(u.prenom, ' ', u.nom, ' n''a pas rendu « ', l.titre, ' » (', d.jours_de_retard, ' jours de retard).'),
                   d.cree_le, NULL, d.emprunt_id, d.id
            FROM agent_decision d
            JOIN emprunt e ON e.id = d.emprunt_id
            JOIN livre l ON l.id = e.livre_id
            JOIN user u ON u.id = e.adherent_id
            WHERE d.action = 'escalader'
              AND e.date_retour_reelle IS NULL
              AND d.id = (SELECT MAX(d2.id) FROM agent_decision d2 WHERE d2.emprunt_id = d.emprunt_id AND d2.action = 'escalader')
            SQL);
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE notification DROP FOREIGN KEY FK_BF5476CAAE7FEF94');
        $this->addSql('ALTER TABLE notification DROP FOREIGN KEY FK_BF5476CABDEE7539');
        $this->addSql('DROP TABLE notification');
    }
}
