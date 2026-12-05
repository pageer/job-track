<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261107215600 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add AI chat conversations, messages and audit actions.';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE ai_action (id INT AUTO_INCREMENT NOT NULL, turn_id VARCHAR(36) NOT NULL, tool_name VARCHAR(64) NOT NULL, operation ENUM(\'create\', \'update\') NOT NULL, entity_type VARCHAR(32) NOT NULL, entity_id INT DEFAULT NULL, summary VARCHAR(255) NOT NULL, changes JSON NOT NULL, created_at DATETIME NOT NULL, conversation_id INT NOT NULL, user_id INT NOT NULL, INDEX IDX_41268EB69AC0396 (conversation_id), INDEX IDX_41268EB6A76ED395 (user_id), INDEX IDX_AI_ACTION_CONVERSATION_CREATED (conversation_id, created_at), INDEX IDX_AI_ACTION_TURN (turn_id), INDEX IDX_AI_ACTION_USER_CREATED (user_id, created_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE ai_conversation (id INT AUTO_INCREMENT NOT NULL, title VARCHAR(160) NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, user_id INT NOT NULL, INDEX IDX_D13CEF47A76ED395 (user_id), INDEX IDX_AI_CONVERSATION_USER_UPDATED (user_id, updated_at), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE ai_message (id INT AUTO_INCREMENT NOT NULL, role ENUM(\'user\', \'assistant\', \'tool\') NOT NULL, content LONGTEXT DEFAULT NULL, tool_calls JSON DEFAULT NULL, tool_call_id VARCHAR(64) DEFAULT NULL, model VARCHAR(120) DEFAULT NULL, turn_id VARCHAR(36) NOT NULL, created_at DATETIME NOT NULL, conversation_id INT NOT NULL, INDEX IDX_8AB83EAC9AC0396 (conversation_id), INDEX IDX_AI_MESSAGE_CONVERSATION_ID (conversation_id, id), INDEX IDX_AI_MESSAGE_TURN (turn_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE ai_action ADD CONSTRAINT FK_41268EB69AC0396 FOREIGN KEY (conversation_id) REFERENCES ai_conversation (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ai_action ADD CONSTRAINT FK_41268EB6A76ED395 FOREIGN KEY (user_id) REFERENCES user (id)');
        $this->addSql('ALTER TABLE ai_conversation ADD CONSTRAINT FK_D13CEF47A76ED395 FOREIGN KEY (user_id) REFERENCES user (id)');
        $this->addSql('ALTER TABLE ai_message ADD CONSTRAINT FK_8AB83EAC9AC0396 FOREIGN KEY (conversation_id) REFERENCES ai_conversation (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE ai_action DROP FOREIGN KEY FK_41268EB69AC0396');
        $this->addSql('ALTER TABLE ai_action DROP FOREIGN KEY FK_41268EB6A76ED395');
        $this->addSql('ALTER TABLE ai_conversation DROP FOREIGN KEY FK_D13CEF47A76ED395');
        $this->addSql('ALTER TABLE ai_message DROP FOREIGN KEY FK_8AB83EAC9AC0396');
        $this->addSql('DROP TABLE ai_action');
        $this->addSql('DROP TABLE ai_conversation');
        $this->addSql('DROP TABLE ai_message');
    }
}
