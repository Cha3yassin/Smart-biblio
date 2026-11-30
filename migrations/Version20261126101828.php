<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261126101828 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE conversation ADD avec_bibliothecaire TINYINT DEFAULT 0 NOT NULL, ADD attente_bibliothecaire TINYINT DEFAULT 0 NOT NULL, ADD reponse_non_lue TINYINT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE conversation_message ADD ecrit_par_id INT DEFAULT NULL, CHANGE auteur auteur VARCHAR(20) NOT NULL');
        $this->addSql('ALTER TABLE conversation_message ADD CONSTRAINT FK_2DEB3E75AAF6E29 FOREIGN KEY (ecrit_par_id) REFERENCES user (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_2DEB3E75AAF6E29 ON conversation_message (ecrit_par_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE conversation DROP avec_bibliothecaire, DROP attente_bibliothecaire, DROP reponse_non_lue');
        $this->addSql('ALTER TABLE conversation_message DROP FOREIGN KEY FK_2DEB3E75AAF6E29');
        $this->addSql('DROP INDEX IDX_2DEB3E75AAF6E29 ON conversation_message');
        $this->addSql('ALTER TABLE conversation_message DROP ecrit_par_id, CHANGE auteur auteur VARCHAR(10) NOT NULL');
    }
}
