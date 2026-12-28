<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Drop the GTFS service-alerts URL: traffic alerts were removed.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE public.gtfs_source DROP COLUMN realtime_alerts_url;');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE public.gtfs_source ADD realtime_alerts_url VARCHAR(1000) DEFAULT NULL;');
    }
}
