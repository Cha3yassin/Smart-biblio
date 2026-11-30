<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261124194321 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Discussions de l\'assistant (reprise des anciens messages)';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE conversation (id INT AUTO_INCREMENT NOT NULL, titre VARCHAR(80) NOT NULL, cree_le DATETIME NOT NULL, maj_le DATETIME NOT NULL, adherent_id INT NOT NULL, INDEX IDX_8A8E26E925F06C5366112C4C (adherent_id, maj_le), INDEX IDX_8A8E26E925F06C53 (adherent_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE conversation ADD CONSTRAINT FK_8A8E26E925F06C53 FOREIGN KEY (adherent_id) REFERENCES user (id) ON DELETE CASCADE');
        // Reprise de l'existant : les anciens messages sont regroupés en une discussion par adhérent et par jour,
        // titrée par la première question du jour. La colonne passe en NOT NULL une fois remplie.
        $this->addSql('ALTER TABLE conversation_message ADD conversation_id INT DEFAULT NULL');
        $this->addSql("INSERT INTO conversation (adherent_id, titre, cree_le, maj_le) SELECT adherent_id, 'Discussion', MIN(cree_le), MAX(cree_le) FROM conversation_message GROUP BY adherent_id, DATE(cree_le)");
        $this->addSql('UPDATE conversation_message m JOIN conversation c ON c.adherent_id = m.adherent_id AND DATE(c.cree_le) = DATE(m.cree_le) SET m.conversation_id = c.id');
        $this->addSql("UPDATE conversation c SET titre = COALESCE((SELECT LEFT(REPLACE(q.contenu, '\n', ' '), 79) FROM conversation_message q WHERE q.conversation_id = c.id AND q.auteur = 'adherent' ORDER BY q.id LIMIT 1), 'Discussion')");
        $this->addSql('ALTER TABLE conversation_message MODIFY conversation_id INT NOT NULL');
        $this->addSql('ALTER TABLE conversation_message ADD CONSTRAINT FK_2DEB3E759AC0396 FOREIGN KEY (conversation_id) REFERENCES conversation (id) ON DELETE CASCADE');
        $this->addSql('CREATE INDEX IDX_2DEB3E759AC0396 ON conversation_message (conversation_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE conversation DROP FOREIGN KEY FK_8A8E26E925F06C53');
        $this->addSql('DROP TABLE conversation');
        $this->addSql('ALTER TABLE conversation_message DROP FOREIGN KEY FK_2DEB3E759AC0396');
        $this->addSql('DROP INDEX IDX_2DEB3E759AC0396 ON conversation_message');
        $this->addSql('ALTER TABLE conversation_message DROP conversation_id');
    }
}
