<?php

namespace App\Tests\Service;

use App\Entity\Border;
use App\Entity\BorderReading;
use App\Service\TomTomClient;
use App\Trip\Place;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class TomTomClientTest extends TestCase
{
    private array $urls = [];

    public function testGoesThroughTheCustomsTowardsGeneva(): void
    {
        $times = $this->createClient()->getTravelTimes($this->createBorder(), BorderReading::TO_GENEVA);

        $this->assertStringContainsString('/calculateRoute/46.19340,6.23410:circle(46.19200,6.20700,100):46.19640,6.18540/json', urldecode($this->urls[0]));
        $this->assertSame(['travel' => 600, 'freeFlow' => 360, 'length' => 4200], $times);
    }

    public function testGoesThroughTheCustomsTowardsFrance(): void
    {
        $this->createClient()->getTravelTimes($this->createBorder(), BorderReading::TO_FRANCE);

        $this->assertStringContainsString('/calculateRoute/46.19640,6.18540:circle(46.19200,6.20700,100):46.19340,6.23410/json', urldecode($this->urls[0]));
    }

    public function testUsesTheShortStretchWhenTheBorderHasNoRoute(): void
    {
        $border = $this->createBorder();
        $border->setFrenchPoint(null, null, null);

        $this->createClient()->getTravelTimes($border, BorderReading::TO_FRANCE);

        $this->assertStringContainsString('/calculateRoute/46.19300,6.20200:46.19100,6.21200/json', urldecode($this->urls[0]));
    }

    public function testTriesAgainOnceWhenTomTomFails(): void
    {
        $client = $this->createClient([new MockResponse('{}', ['http_code' => 500])]);

        $times = $client->getTravelTimes($this->createBorder(), BorderReading::TO_GENEVA);

        $this->assertCount(2, $this->urls);
        $this->assertSame(600, $times['travel']);
        $this->assertNull($client->getLastError());
    }

    public function testGivesUpAfterTwoFailuresAndKeepsTheErrorCode(): void
    {
        $client = $this->createClient([
            new MockResponse('{}', ['http_code' => 500]),
            new MockResponse('{}', ['http_code' => 500]),
        ]);

        $this->assertNull($client->getTravelTimes($this->createBorder(), BorderReading::TO_GENEVA));
        $this->assertCount(2, $this->urls);
        $this->assertSame('HTTP 500', $client->getLastError());
    }

    public function testTripAsksForTheArrivalTime(): void
    {
        $trip = $this->createClient()->getTrip(new Place('Départ', 46.1934, 6.2341), new Place('Arrivée', 46.2010, 6.1510), new \DateTimeImmutable('2026-12-16 08:30'), true);

        $url = urldecode($this->urls[0]);
        $this->assertStringContainsString('/calculateRoute/46.19340,6.23410:46.20100,6.15100/json', $url);
        $this->assertStringContainsString('arriveAt=2026-12-16T08:30:00', $url);
        $this->assertSame(['travel' => 600, 'freeFlow' => 360, 'points' => []], $trip);
    }

    public function testReturnsNullWithoutKey(): void
    {
        $client = new TomTomClient(new MockHttpClient(), '');

        $this->assertNull($client->getTravelTimes($this->createBorder(), BorderReading::TO_GENEVA));
    }

    // $failures : réponses d'erreur renvoyées avant la bonne réponse.
    private function createClient(array $failures = []): TomTomClient
    {
        $httpClient = new MockHttpClient(function (string $method, string $url) use (&$failures) {
            $this->urls[] = $url;

            if ($failures) {
                return array_shift($failures);
            }

            return new MockResponse(json_encode(['routes' => [['summary' => [
                'lengthInMeters' => 4200,
                'travelTimeInSeconds' => 600,
                'noTrafficTravelTimeInSeconds' => 360,
            ]]]]));
        });

        return new TomTomClient($httpClient, 'cle-de-test', 0);
    }

    private function createBorder(): Border
    {
        return (new Border())
            ->setName('Moillesulaz')
            ->setStartLat(46.19100)
            ->setStartLng(6.21200)
            ->setEndLat(46.19300)
            ->setEndLng(6.20200)
            ->setFrenchPoint('Annemasse', 46.1934, 6.2341)
            ->setSwissPoint('Chêne-Bougeries', 46.1964, 6.1854);
    }
}
