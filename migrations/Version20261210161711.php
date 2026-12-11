<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261210161711 extends AbstractMigration
{
    // Trajet mesuré pour chaque douane : une commune française, une commune suisse (coordonnées OpenStreetMap).
    private const ROUTES = [
        'moillesulaz' => ['Annemasse', 46.19340, 6.23411, 'Chêne-Bougeries', 46.19636, 6.18541],
        'thonex-vallard' => ['Étrembières', 46.17865, 6.22618, 'Chêne-Bougeries', 46.19636, 6.18541],
        'veyrier' => ['Étrembières', 46.17865, 6.22618, 'Carouge', 46.18467, 6.13968],
        'croix-de-rozon' => ['Bossey', 46.15166, 6.15886, 'Carouge', 46.18467, 6.13968],
        'bardonnex' => ['Neydens', 46.12086, 6.10398, 'Plan-les-Ouates', 46.16831, 6.11789],
        'perly' => ['Neydens', 46.12086, 6.10398, 'Plan-les-Ouates', 46.16831, 6.11789],
    ];

    public function getDescription(): string
    {
        return 'Mesure de chaque douane sur un vrai trajet et dans les 2 sens';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE border ADD french_point_name VARCHAR(100) DEFAULT NULL, ADD french_point_lat DOUBLE PRECISION DEFAULT NULL, ADD french_point_lng DOUBLE PRECISION DEFAULT NULL, ADD swiss_point_name VARCHAR(100) DEFAULT NULL, ADD swiss_point_lat DOUBLE PRECISION DEFAULT NULL, ADD swiss_point_lng DOUBLE PRECISION DEFAULT NULL');
        $this->addSql('ALTER TABLE border_reading ADD direction VARCHAR(10) DEFAULT NULL');
        $this->addSql('CREATE INDEX IDX_841C21CB7C210FDD3E4AD1B3FF8CEB12 ON border_reading (border_id, direction, measured_at)');

        foreach (self::ROUTES as $slug => [$frenchName, $frenchLat, $frenchLng, $swissName, $swissLat, $swissLng]) {
            $this->addSql(
                'UPDATE border SET french_point_name = ?, french_point_lat = ?, french_point_lng = ?, swiss_point_name = ?, swiss_point_lat = ?, swiss_point_lng = ? WHERE slug = ?',
                [$frenchName, $frenchLat, $frenchLng, $swissName, $swissLat, $swissLng, $slug],
            );
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE border DROP french_point_name, DROP french_point_lat, DROP french_point_lng, DROP swiss_point_name, DROP swiss_point_lat, DROP swiss_point_lng');
        $this->addSql('DROP INDEX IDX_841C21CB7C210FDD3E4AD1B3FF8CEB12 ON border_reading');
        $this->addSql('ALTER TABLE border_reading DROP direction');
    }
}
