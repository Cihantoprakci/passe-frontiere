<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Compteur de visites anonyme';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE visit_count (id INT AUTO_INCREMENT NOT NULL, day DATE NOT NULL, page VARCHAR(150) NOT NULL, source VARCHAR(30) NOT NULL, views INT NOT NULL, UNIQUE INDEX visit_count_unique (day, page, source), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE visit_count');
    }
}
