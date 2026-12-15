<?php

namespace App\Tests\Service;

use App\Entity\BorderReading;
use App\Service\TrainClient;
use App\Tests\FakeApi;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class TrainClientTest extends TestCase
{
    public function testReadsTrains(): void
    {
        $trains = $this->createTrainClient([FakeApi::connection('+10 minutes', '+33 minutes', 4)])->getNextTrains('Annemasse');

        $this->assertCount(1, $trains);
        $this->assertSame('L1', $trains[0]['line']);
        $this->assertSame('Coppet', $trains[0]['direction']);
        $this->assertSame(4, $trains[0]['delay']);
        $this->assertSame(23, $trains[0]['minutes']);
    }

    public function testKeepsOnlyTrainsThatCanStillBeTaken(): void
    {
        $trains = $this->createTrainClient([
            FakeApi::connection('-10 minutes', '+13 minutes'),
            FakeApi::connection('-2 minutes', '+21 minutes', 6),
            FakeApi::connection('+20 minutes', '+43 minutes'),
        ])->getNextTrains('Annemasse');

        $this->assertCount(2, $trains);
        $this->assertSame(6, $trains[0]['delay']);
    }

    public function testIgnoresTramsAndBuses(): void
    {
        $trains = $this->createTrainClient([
            FakeApi::connection('+5 minutes', '+40 minutes', 0, 'T'),
            FakeApi::connection('+10 minutes', '+33 minutes'),
        ])->getNextTrains('Annemasse');

        $this->assertCount(1, $trains);
        $this->assertSame('L1', $trains[0]['line']);
    }

    public function testLimitDoesNotDependOnCache(): void
    {
        $client = $this->createTrainClient([
            FakeApi::connection('+5 minutes', '+28 minutes'),
            FakeApi::connection('+20 minutes', '+43 minutes'),
            FakeApi::connection('+35 minutes', '+58 minutes'),
        ]);

        $this->assertCount(1, $client->getNextTrains('Annemasse', 1));
        $this->assertCount(3, $client->getNextTrains('Annemasse', 3));
    }

    public function testAsksForTheWayHomeFromGeneva(): void
    {
        $urls = [];
        $httpClient = new MockHttpClient(function (string $method, string $url) use (&$urls) {
            $urls[] = urldecode($url);

            return new MockResponse(json_encode(['connections' => [FakeApi::connection()]]));
        });
        $client = new TrainClient($httpClient, new ArrayAdapter());

        $client->getNextTrains('Annemasse', 3, null, BorderReading::TO_GENEVA);
        $client->getNextTrains('Annemasse', 3, null, BorderReading::TO_FRANCE);

        $this->assertStringContainsString('from=Annemasse&to=Genève-Cornavin', $urls[0]);
        $this->assertStringContainsString('from=Genève-Cornavin&to=Annemasse', $urls[1]);
    }

    public function testReturnsNothingWhenApiIsDown(): void
    {
        $client = new TrainClient(new MockHttpClient(new MockResponse('', ['http_code' => 503])), new ArrayAdapter());

        $this->assertSame([], $client->getNextTrains('Annemasse'));
    }

    private function createTrainClient(array $connections): TrainClient
    {
        $response = new MockResponse(json_encode(['connections' => $connections]));

        return new TrainClient(new MockHttpClient([$response]), new ArrayAdapter());
    }
}
