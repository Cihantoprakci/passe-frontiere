<?php

namespace App\Tests;

use Symfony\Component\HttpClient\Response\MockResponse;

class FakeApi
{
    public static bool $trainsDown = false;

    public function __invoke(string $method, string $url): MockResponse
    {
        if (str_contains($url, 'opendata.ch/v1/locations')) {
            return self::json(['stations' => str_contains($url, 'deffaugt') ? [
                ['name' => 'Annemasse, Place Deffaugt', 'id' => '1402658', 'coordinate' => ['x' => 46.194475, 'y' => 6.236725], 'icon' => 'tram'],
            ] : []]);
        }

        if (str_contains($url, 'geo.admin.ch') || str_contains($url, 'data.geopf.fr')) {
            return self::json([]);
        }

        if (str_contains($url, 'transport.opendata.ch')) {
            return self::$trainsDown ? new MockResponse('', ['http_code' => 503]) : self::json(['connections' => [self::connection()]]);
        }

        if (str_contains($url, 'api.tomtom.com')) {
            return self::json(['routes' => [[
                'summary' => ['travelTimeInSeconds' => 300, 'noTrafficTravelTimeInSeconds' => 120],
                // Passe par la douane de test d'AppTestCase.
                'legs' => [['points' => [['latitude' => 46.19208, 'longitude' => 6.20715]]]],
            ]]]);
        }

        if (str_contains($url, 'open-meteo.com')) {
            return self::json(['current' => ['temperature_2m' => 8.4, 'weather_code' => 3]]);
        }

        return self::json(['rates' => ['CHF' => 0.9321]]);
    }

    public static function connection(string $departure = '+5 minutes', string $arrival = '+28 minutes', int $delay = 0, string $category = 'R'): array
    {
        $departureTime = (new \DateTimeImmutable($departure))->format(\DateTimeInterface::ATOM);
        $arrivalTime = (new \DateTimeImmutable($arrival))->format(\DateTimeInterface::ATOM);

        return [
            'from' => [
                'departure' => $departureTime,
                'delay' => $delay,
                'platform' => null,
            ],
            'to' => ['arrival' => $arrivalTime],
            'duration' => '00d00:23:00',
            'sections' => [[
                'journey' => ['number' => 'L1', 'category' => $category, 'to' => 'Coppet'],
                'departure' => ['station' => ['name' => 'Annemasse'], 'departure' => $departureTime, 'delay' => $delay],
                'arrival' => ['station' => ['name' => 'Genève-Cornavin'], 'arrival' => $arrivalTime],
            ]],
        ];
    }

    private static function json(array $data): MockResponse
    {
        return new MockResponse(json_encode($data));
    }
}
