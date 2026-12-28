<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Latitude and longitude matching questions';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE asked_questions ADD coordinate VARCHAR(16) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE asked_questions DROP coordinate');
    }
}
