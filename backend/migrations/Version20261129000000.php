<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Adds the api_token table for MCP bearer tokens and makes ai_action.conversation
 * nullable so MCP tool calls (which have no chat conversation) can write audit rows.
 */
final class Version20261129000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add api_token for MCP bearer tokens; make ai_action.conversation nullable.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE api_token (id INT AUTO_INCREMENT NOT NULL, user_id INT NOT NULL, token_hash CHAR(64) NOT NULL, token_prefix VARCHAR(12) NOT NULL, label VARCHAR(64) NOT NULL, created_at DATETIME NOT NULL, last_used_at DATETIME DEFAULT NULL, expires_at DATETIME DEFAULT NULL, UNIQUE INDEX UNIQ_API_TOKEN_HASH (token_hash), INDEX IDX_API_TOKEN_USER_CREATED (user_id, created_at), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE api_token ADD CONSTRAINT FK_API_TOKEN_USER FOREIGN KEY (user_id) REFERENCES user (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ai_action CHANGE conversation_id conversation_id INT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // MCP audit rows have a null conversation and cannot survive NOT NULL.
        $this->addSql('DELETE FROM ai_action WHERE conversation_id IS NULL');
        $this->addSql('ALTER TABLE ai_action CHANGE conversation_id conversation_id INT NOT NULL');
        $this->addSql('ALTER TABLE api_token DROP FOREIGN KEY FK_API_TOKEN_USER');
        $this->addSql('DROP TABLE api_token');
    }
}
