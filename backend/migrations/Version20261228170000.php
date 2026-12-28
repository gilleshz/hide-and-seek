<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Weather questions on asked questions';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE asked_questions ADD weather_metric VARCHAR(16) DEFAULT NULL');
        $this->addSql('ALTER TABLE asked_questions ADD weather_snapshot JSON DEFAULT NULL');
        $this->addSql('ALTER TABLE asked_questions ADD weather_seeker_value INT DEFAULT NULL');
        $this->addSql('ALTER TABLE asked_questions ADD weather_answer VARCHAR(8) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE asked_questions DROP weather_metric');
        $this->addSql('ALTER TABLE asked_questions DROP weather_snapshot');
        $this->addSql('ALTER TABLE asked_questions DROP weather_seeker_value');
        $this->addSql('ALTER TABLE asked_questions DROP weather_answer');
    }
}
