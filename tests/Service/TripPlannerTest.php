<?php

namespace App\Tests\Service;

use App\Service\PlaceFinder;
use App\Service\TripPlanner;
use App\Trip\Place;
use App\Trip\TripSearch;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class TripPlannerTest extends TestCase
{
    private const NOW = '2026-12-16 07:00';

    // Réponses de l'API, par numéro d'arrêt de départ. Sans réponse prévue, l'API est en panne.
    private array $connections = [];

    private array $nearbyStops = [];

    private array $queries = [];

    public function testDescribesEachStep(): void
    {
        $this->connections['1402658'] = [$this->connection(
            $this->ride('T', '17', 'Annemasse, Place Deffaugt', '07:10', 'Genève, Rive', '07:30', 'Lancy-Pont-Rouge, gare'),
            $this->walk('Genève, Rive', 'Genève, Molard', 240),
            $this->ride('B', '7', 'Genève, Molard', '07:36', 'Genève, Hôpital', '07:44'),
        )];

        $trip = $this->getTrips($this->stop('Place Deffaugt', '1402658'), $this->stop('Hôpital', '8592837'))[0];

        $this->assertSame(['tram', 'walk', 'bus'], array_column($trip['legs'], 'kind'));
        $this->assertSame('Tram 17', $trip['legs'][0]['label']);
        $this->assertSame('Lancy-Pont-Rouge, gare', $trip['legs'][0]['direction']);
        $this->assertSame('Bus 7', $trip['legs'][2]['label']);
        $this->assertSame('Place Deffaugt', $trip['legs'][0]['from']);
        $this->assertSame('Hôpital', $trip['legs'][2]['to']);
        $this->assertSame(1, $trip['transfers']);
        $this->assertSame(4, $trip['walkMinutes']);
        $this->assertSame(34, $trip['minutes']);
    }

    public function testTrainDelayPushesTheArrival(): void
    {
        $ride = $this->ride('R', 'L1', 'Annemasse', '07:10', 'Genève', '07:33');
        $ride['departure']['delay'] = 5;
        $this->connections['8774549'] = [$this->connection($ride)];

        $trip = $this->getTrips($this->stop('Annemasse', '8774549'), $this->stop('Genève', '8501008'))[0];

        $this->assertSame('L1', $trip['legs'][0]['label']);
        $this->assertSame('07:38', $trip['arrival']->format('H:i'));
    }

    public function testKeepsLaterDeparturesOfTheSameLineTogether(): void
    {
        foreach (['07:05', '07:12', '07:19', '07:26'] as $time) {
            $arrival = (new \DateTimeImmutable($time))->modify('+25 minutes')->format('H:i');
            $this->connections['1402658'][] = $this->connection($this->ride('T', '17', 'Place Deffaugt', $time, 'Genève, Rive', $arrival));
        }

        $trips = $this->getTrips($this->stop('Place Deffaugt', '1402658'), $this->stop('Rive', '8587057'));

        $this->assertCount(1, $trips);
        $this->assertSame('07:05', $trips[0]['departure']->format('H:i'));
        $this->assertSame(['07:12', '07:19'], array_map(fn ($date) => $date->format('H:i'), $trips[0]['next']));
    }

    public function testDropsATripThatIsWorseInEveryWay(): void
    {
        $this->connections['1402658'] = [
            $this->connection($this->ride('T', '17', 'A', '07:05', 'B', '07:30')),
            $this->connection($this->ride('B', '5', 'A', '07:05', 'C', '07:20'), $this->ride('B', '9', 'C', '07:30', 'B', '07:45')),
        ];

        $trips = $this->getTrips($this->stop('A', '1402658'), $this->stop('B', '8587057'));

        $this->assertCount(1, $trips);
        $this->assertSame('Tram 17', $trips[0]['legs'][0]['label']);
    }

    public function testKeepsAFasterTripWithOneMoreChange(): void
    {
        $this->connections['1402658'] = [
            $this->connection($this->ride('T', '17', 'A', '07:05', 'B', '07:30')),
            $this->connection($this->ride('B', '5', 'A', '07:05', 'C', '07:15'), $this->ride('B', '9', 'C', '07:20', 'B', '07:29')),
        ];

        $trips = $this->getTrips($this->stop('A', '1402658'), $this->stop('B', '8587057'));

        // Une minute gagnée ne vaut pas un changement : le direct reste conseillé, l'autre est signalé.
        $this->assertSame([0, 1], array_column($trips, 'transfers'));
        $this->assertSame([false, true], array_column($trips, 'earliest'));
    }

    public function testInFranceItWalksToTheNearbyTram(): void
    {
        $home = new Place('Chez moi', 46.1930, 6.2360);
        $this->nearbyStops = [['Place Deffaugt', '1402658', 46.1945, 6.2367, 'tram']];
        $this->connections['1402658'] = [$this->connection($this->ride('T', '17', 'Place Deffaugt', '07:10', 'Genève, Rive', '07:35'))];

        $trip = $this->getTrips($home, $this->stop('Rive', '8587057'))[0];

        $this->assertSame(['walk', 'tram'], array_column($trip['legs'], 'kind'));
        $this->assertSame(['Chez moi', 'Place Deffaugt', 4], [$trip['legs'][0]['from'], $trip['legs'][0]['to'], $trip['legs'][0]['minutes']]);
        $this->assertSame('07:06', $trip['departure']->format('H:i'));
        $this->assertSame('07:04', $this->queries[0]['time']);
    }

    public function testInSwitzerlandTheSourceFindsTheWayFromThePoint(): void
    {
        $work = new Place('Bureau', 46.2010, 6.1500);
        $this->nearbyStops = [['Genève, Rive', '8587057', 46.2012, 6.1510, 'tram']];
        $this->connections['1402658'] = [$this->connection($this->ride('T', '17', 'A', '07:10', 'Genève, Rive', '07:35'), $this->walk('Genève, Rive', 'x', 120))];

        $trip = $this->getTrips($this->stop('A', '1402658'), $work)[0];

        $this->assertSame('46.201000,6.150000', $this->queries[0]['to']);
        $this->assertSame('Bureau', $trip['legs'][1]['to']);
    }

    public function testArrivingOnTimePrefersLeavingLate(): void
    {
        $this->connections['1402658'] = [
            $this->connection($this->ride('T', '17', 'A', '07:30', 'B', '07:55')),
            $this->connection($this->ride('T', '17', 'A', '07:50', 'B', '08:15')),
            $this->connection($this->ride('T', '17', 'A', '08:10', 'B', '08:35')),
        ];

        $trips = $this->getTrips($this->stop('A', '1402658'), $this->stop('B', '8587057'), TripSearch::ARRIVE_BY, '2026-12-16T08:30');

        $this->assertSame('1', $this->queries[0]['isArrivalTime']);
        $this->assertSame('07:50', $trips[0]['departure']->format('H:i'));
        $this->assertSame('07:30', $trips[0]['next'][0]->format('H:i'));
    }

    public function testShortTripCanBeWalked(): void
    {
        $trips = $this->getTrips(new Place('Ici', 46.2000, 6.1500, '8587057'), new Place('Là', 46.2040, 6.1500, '8587058'));

        $this->assertCount(1, $trips);
        $this->assertSame(['walk'], array_column($trips[0]['legs'], 'kind'));
        $this->assertSame(8, $trips[0]['minutes']);
    }

    public function testSaysWhenTheSourceIsDown(): void
    {
        $result = $this->createPlanner()->getTrips($this->search($this->stop('A', '1402658'), $this->stop('B', '8587057')));

        $this->assertSame(['trips' => [], 'down' => true], $result);
    }

    private function getTrips(Place $from, Place $to, string $mode = TripSearch::NOW, string $time = ''): array
    {
        return $this->createPlanner()->getTrips($this->search($from, $to, $mode, $time))['trips'];
    }

    private function search(Place $from, Place $to, string $mode = TripSearch::NOW, string $time = ''): TripSearch
    {
        return TripSearch::create($from, $to, $mode, $time, new \DateTimeImmutable(self::NOW));
    }

    private function createPlanner(): TripPlanner
    {
        $httpClient = new MockHttpClient(function (string $method, string $url) {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

            if (str_contains($url, '/locations')) {
                return new MockResponse(json_encode(['stations' => array_map(fn (array $stop) => [
                    'name' => $stop[0], 'id' => $stop[1], 'coordinate' => ['x' => $stop[2], 'y' => $stop[3]], 'icon' => $stop[4],
                ], $this->nearbyStops)]));
            }

            $this->queries[] = $query;
            $connections = $this->connections[$query['from']] ?? null;

            return $connections ? new MockResponse(json_encode(['connections' => $connections])) : new MockResponse('', ['http_code' => 503]);
        });
        $cache = new ArrayAdapter();

        return new TripPlanner($httpClient, $cache, new PlaceFinder($httpClient, $cache));
    }

    // Deux arrêts éloignés, pour que la marche seule ne soit jamais proposée.
    private function stop(string $name, string $id): Place
    {
        return str_starts_with($id, '85') ? new Place($name, 46.2010, 6.1500, $id, 'stop') : new Place($name, 46.1945, 6.2367, $id, 'stop');
    }

    private function connection(array ...$sections): array
    {
        $end = $sections[array_key_last($sections)];

        return [
            'from' => ['departure' => $sections[0]['departure']['departure']],
            'to' => ['arrival' => $end['arrival']['arrival'] ?? $sections[array_key_last($sections) - 1]['arrival']['arrival']],
            'sections' => $sections,
        ];
    }

    private function ride(string $category, string $number, string $from, string $departure, string $to, string $arrival, string $direction = 'Terminus'): array
    {
        return [
            'journey' => ['category' => $category, 'number' => $number, 'to' => $direction, 'passList' => [[], [], []]],
            'departure' => ['station' => ['name' => $from], 'departure' => $this->date($departure), 'delay' => null, 'platform' => null],
            'arrival' => ['station' => ['name' => $to], 'arrival' => $this->date($arrival)],
        ];
    }

    private function walk(string $from, string $to, int $seconds): array
    {
        return [
            'journey' => null,
            'walk' => ['duration' => $seconds],
            'departure' => ['station' => ['name' => $from]],
            'arrival' => ['station' => ['name' => $to]],
        ];
    }

    private function date(string $time): string
    {
        return (new \DateTimeImmutable('2026-12-16 ' . $time))->format(\DateTimeInterface::ATOM);
    }
}
