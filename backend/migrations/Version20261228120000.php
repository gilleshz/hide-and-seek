<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Replace the single rules variant of a game with a list of custom rules.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE games ADD custom_rules JSON DEFAULT '[]' NOT NULL");
        $this->addSql("UPDATE games SET custom_rules = '[\"compact_thermometer\"]' WHERE rules_variant = 'compact'");
        $this->addSql('ALTER TABLE games DROP rules_variant');
    }

    public function down(Schema $schema): void
    {
        $this->addSql("ALTER TABLE games ADD rules_variant VARCHAR(16) DEFAULT 'official' NOT NULL");
        $this->addSql(
            "UPDATE games SET rules_variant = 'compact' WHERE custom_rules::jsonb @> '[\"compact_thermometer\"]'",
        );
        $this->addSql('ALTER TABLE games DROP custom_rules');
    }
}
