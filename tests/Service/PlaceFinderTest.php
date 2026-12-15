<?php

namespace App\Tests\Service;

use App\Service\PlaceFinder;
use App\Trip\Place;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class PlaceFinderTest extends TestCase
{
    private array $stations = [];

    private array $french = [];

    private array $swiss = [];

    private array $urls = [];

    public function testStopsComeFirst(): void
    {
        $this->stations = [$this->station('Annemasse, Place Deffaugt', '1402658', 'tram')];
        $this->french = [$this->frenchAddress('Place Jean Deffaugt', '74100', 'Annemasse')];

        $places = $this->createFinder()->search('deffaugt');

        $this->assertSame(['Annemasse, Place Deffaugt', 'Place Jean Deffaugt, 74100 Annemasse'], array_column($places, 'name'));
        $this->assertSame('1402658', $places[0]->stopId);
        $this->assertSame('tram', $places[0]->kind);
    }

    public function testAddressesComeFirstWithANumber(): void
    {
        $this->stations = [$this->station('Genève, Lausanne 20', '8587058', 'bus')];
        $this->swiss = [['attrs' => ['label' => 'Rue de Lausanne 20 <b>1201 Genève</b>', 'lat' => 46.2114, 'lon' => 6.1446]]];

        $this->assertSame('Rue de Lausanne 20, 1201 Genève', $this->createFinder()->search('lausanne 20')[0]->name);
    }

    public function testIgnoresAccentsAndDropsUnrelatedAddresses(): void
    {
        $this->french = [$this->frenchAddress('Rue de Genève', '74240', 'Gaillard'), $this->frenchAddress('Chemin du Marais', '74100', 'Annemasse')];

        $this->assertSame(['Rue de Genève, 74240 Gaillard'], array_column($this->createFinder()->search('rue de geneve'), 'name'));
    }

    public function testKeepsCloseStopsWhenNothingMatches(): void
    {
        $this->stations = [$this->station('Genève, Cornavin', '8587907', 'tram')];

        $this->assertSame('Genève, Cornavin', $this->createFinder()->search('cornavain')[0]->name);
    }

    public function testDropsPlacesOutsideTheArea(): void
    {
        $this->stations = [['name' => 'Aigle, place du Marché', 'id' => '8501400', 'coordinate' => ['x' => 46.3167, 'y' => 6.9667], 'icon' => 'train']];

        $this->assertSame([], $this->createFinder()->search('place du marché'));
    }

    public function testKnowsTheHospitalByItsShortName(): void
    {
        $this->createFinder()->search('HUG');

        $this->assertStringContainsString('Hôpital', urldecode($this->urls[0]));
    }

    public function testDoesNotSearchShortTexts(): void
    {
        $this->assertSame([], $this->createFinder()->search(' ab '));
        $this->assertSame([], $this->urls);
    }

    public function testPlaceReferenceGoesBothWays(): void
    {
        $place = new Place('Place Deffaugt', 46.194475, 6.236725, '1402658');

        $this->assertSame('46.194475,6.236725,1402658', $place->getRef());
        $this->assertSame('1402658', Place::fromRef('Place Deffaugt', $place->getRef())->stopId);
        $this->assertNull(Place::fromRef('Paris', '48.856600,2.352200'));
        $this->assertNull(Place::fromRef('', '46.194475,6.236725'));
        $this->assertNull(Place::fromRef('Annemasse', 'n\'importe quoi'));
    }

    private function createFinder(): PlaceFinder
    {
        $httpClient = new MockHttpClient(function (string $method, string $url) {
            $this->urls[] = $url;

            return new MockResponse(json_encode(match (true) {
                str_contains($url, 'opendata.ch') => ['stations' => $this->stations],
                str_contains($url, 'geo.admin.ch') => ['results' => $this->swiss],
                default => ['features' => $this->french],
            }));
        });

        return new PlaceFinder($httpClient, new ArrayAdapter());
    }

    private function station(string $name, string $id, string $icon): array
    {
        return ['name' => $name, 'id' => $id, 'coordinate' => ['x' => 46.1945, 'y' => 6.2367], 'icon' => $icon];
    }

    private function frenchAddress(string $name, string $postcode, string $city): array
    {
        return ['geometry' => ['coordinates' => [6.2358, 46.1948]], 'properties' => ['name' => $name, 'postcode' => $postcode, 'city' => $city]];
    }
}
