<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Random-location photo target on asked questions';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE asked_questions ADD random_target JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE asked_questions DROP random_target');
    }
}
