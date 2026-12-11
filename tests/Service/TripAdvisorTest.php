<?php

namespace App\Tests\Service;

use App\Entity\BorderReading;
use App\Service\TripAdvisor;
use PHPUnit\Framework\TestCase;

class TripAdvisorTest extends TestCase
{
    private TripAdvisor $advisor;

    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->advisor = new TripAdvisor();
        $this->now = new \DateTimeImmutable('2026-12-01 07:00');
    }

    public function testCarMinutesWithoutReading(): void
    {
        $this->assertSame(22, $this->advisor->getCarMinutes('Annemasse', null));
    }

    public function testCarMinutesAddsBorderDelay(): void
    {
        $reading = $this->createReading('06:50');

        $this->assertSame(32, $this->advisor->getCarMinutes('Annemasse', $reading, $this->now));
    }

    public function testCarMinutesIgnoresOldReading(): void
    {
        $reading = $this->createReading('05:44');

        $this->assertSame(22, $this->advisor->getCarMinutes('Annemasse', $reading, $this->now));
    }

    public function testCarMinutesForUnknownStation(): void
    {
        $this->assertSame(30, $this->advisor->getCarMinutes('Lyon', null));
    }

    public function testTrainMinutesIncludesWaitAndDelay(): void
    {
        $train = [
            'departure' => new \DateTimeImmutable('2026-12-01 07:25'),
            'arrival' => new \DateTimeImmutable('2026-12-01 07:48'),
            'delay' => 3,
            'minutes' => 23,
        ];

        $this->assertSame(51, $this->advisor->getTrainMinutes($train, $this->now));
        $this->assertNull($this->advisor->getTrainMinutes(null, $this->now));
    }

    public function testDepartureTimeUsesCommuteWhenItIsSoon(): void
    {
        $leaveAt = new \DateTimeImmutable('07:40');

        $this->assertEquals(new \DateTimeImmutable('2026-12-01 07:40'), $this->advisor->getDepartureTime($leaveAt, $this->now));
    }

    public function testDepartureTimeIsNowOtherwise(): void
    {
        $this->assertSame($this->now, $this->advisor->getDepartureTime(null, $this->now));
        $this->assertSame($this->now, $this->advisor->getDepartureTime(new \DateTimeImmutable('06:30'), $this->now));
        $this->assertSame($this->now, $this->advisor->getDepartureTime(new \DateTimeImmutable('09:00'), $this->now));
    }

    public function testTrainIsBestWhenFaster(): void
    {
        $this->assertSame(['best' => 'train', 'gain' => 5], $this->advisor->compare(28, 23));
    }

    public function testCarIsBestWhenFaster(): void
    {
        $this->assertSame(['best' => 'car', 'gain' => 8], $this->advisor->compare(22, 30));
    }

    public function testNoAdviceWhenNoTrain(): void
    {
        $this->assertSame(['best' => null, 'gain' => 0], $this->advisor->compare(22, null));
    }

    private function createReading(string $time): BorderReading
    {
        $reading = new BorderReading();
        $reading->setMeasuredAt(new \DateTimeImmutable('2026-12-01 ' . $time));
        $reading->setDelaySeconds(600);

        return $reading;
    }
}
