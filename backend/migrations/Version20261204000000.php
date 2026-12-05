<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Adds ai_action.target_id: the id of the parent the UI should link to when it
 * differs from entity_id (job_note rows carry the note id but link to their job).
 */
final class Version20261204000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add ai_action.target_id for nested-entity audit links.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ai_action ADD target_id INT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE ai_action DROP target_id');
    }
}
