<?php

namespace App\Tests;

use Symfony\Component\HttpClient\Response\MockResponse;

class FakeApi
{
    public static bool $trainsDown = false;

    public function __invoke(string $method, string $url): MockResponse
    {
        if (str_contains($url, 'transport.opendata.ch')) {
            return self::$trainsDown ? new MockResponse('', ['http_code' => 503]) : self::json(['connections' => [self::connection()]]);
        }

        if (str_contains($url, 'api.tomtom.com')) {
            return self::json(['routes' => [['summary' => ['travelTimeInSeconds' => 300, 'noTrafficTravelTimeInSeconds' => 120]]]]);
        }

        if (str_contains($url, 'open-meteo.com')) {
            return self::json(['current' => ['temperature_2m' => 8.4, 'weather_code' => 3]]);
        }

        return self::json(['rates' => ['CHF' => 0.9321]]);
    }

    public static function connection(string $departure = '+5 minutes', string $arrival = '+28 minutes', int $delay = 0): array
    {
        return [
            'from' => [
                'departure' => (new \DateTimeImmutable($departure))->format(\DateTimeInterface::ATOM),
                'delay' => $delay,
                'platform' => null,
            ],
            'to' => ['arrival' => (new \DateTimeImmutable($arrival))->format(\DateTimeInterface::ATOM)],
            'duration' => '00d00:23:00',
            'sections' => [['journey' => ['number' => 'L1', 'category' => 'R', 'to' => 'Coppet']]],
        ];
    }

    private static function json(array $data): MockResponse
    {
        return new MockResponse(json_encode($data));
    }
}
