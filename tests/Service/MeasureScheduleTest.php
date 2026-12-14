<?php

namespace App\Tests\Service;

use App\Entity\BorderReading;
use App\Service\MeasureSchedule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MeasureScheduleTest extends TestCase
{
    #[DataProvider('getMoments')]
    public function testMeasuresTheRightDirections(string $moment, array $expected): void
    {
        $schedule = new MeasureSchedule();

        $this->assertSame($expected, $schedule->getDirectionsDue(new \DateTimeImmutable($moment)));
    }

    public static function getMoments(): array
    {
        $geneva = BorderReading::TO_GENEVA;
        $france = BorderReading::TO_FRANCE;

        // Le jeudi 10 décembre 2026 est un jour de semaine, le samedi 12 un jour de week-end.
        return [
            'nuit' => ['2026-12-10 03:00', []],
            'tard le soir' => ['2026-12-10 22:05', []],
            'début de la pointe du matin' => ['2026-12-10 06:00', [$geneva, $france]],
            'pointe du matin' => ['2026-12-10 07:30', [$geneva]],
            'fin de la pointe du matin' => ['2026-12-10 10:00', [$geneva, $france]],
            'milieu de journée, début d\'heure' => ['2026-12-10 12:05', [$geneva, $france]],
            'milieu de journée, quart d\'heure suivant' => ['2026-12-10 12:20', []],
            'pointe du soir' => ['2026-12-10 17:20', [$france]],
            'fin de la pointe du soir' => ['2026-12-10 19:45', []],
            'dernière heure mesurée' => ['2026-12-10 21:10', [$geneva, $france]],
            'samedi matin, quart d\'heure suivant' => ['2026-12-12 07:30', []],
            'samedi matin, début d\'heure' => ['2026-12-12 07:05', [$geneva, $france]],
        ];
    }

    public function testCatchesUpADirectionWhoseLastMeasureIsTooOld(): void
    {
        $schedule = new MeasureSchedule();
        $now = new \DateTimeImmutable('2026-12-10 14:20');
        $last = [
            BorderReading::TO_GENEVA => new \DateTimeImmutable('2026-12-10 13:02'),
            BorderReading::TO_FRANCE => new \DateTimeImmutable('2026-12-10 14:02'),
        ];

        $this->assertSame([BorderReading::TO_GENEVA], $schedule->getDirectionsDue($now, $last));
    }

    public function testCatchesUpWhenNothingWasMeasuredYet(): void
    {
        $schedule = new MeasureSchedule();

        $this->assertSame(
            [BorderReading::TO_GENEVA, BorderReading::TO_FRANCE],
            $schedule->getDirectionsDue(new \DateTimeImmutable('2026-12-10 14:20'), []),
        );
    }

    public function testNeverCatchesUpAtNight(): void
    {
        $schedule = new MeasureSchedule();

        $this->assertSame([], $schedule->getDirectionsDue(new \DateTimeImmutable('2026-12-10 23:20'), []));
    }

    public function testDoesNotAddCallsWhenMeasuresAreOnTime(): void
    {
        $schedule = new MeasureSchedule();
        $last = [
            BorderReading::TO_GENEVA => new \DateTimeImmutable('2026-12-10 14:02'),
            BorderReading::TO_FRANCE => new \DateTimeImmutable('2026-12-10 14:02'),
        ];

        $this->assertSame([], $schedule->getDirectionsDue(new \DateTimeImmutable('2026-12-10 14:47'), $last));
    }

    public function testStaysUnderTheFreeTomTomQuota(): void
    {
        $schedule = new MeasureSchedule();
        $calls = 0;

        // Décembre 2026 : 31 jours, un appel du relevé toutes les 15 minutes, 6 douanes.
        $moment = new \DateTimeImmutable('2026-12-01 00:00');
        while ($moment < new \DateTimeImmutable('2027-01-01 00:00')) {
            $calls += count($schedule->getDirectionsDue($moment)) * 6;
            $moment = $moment->modify('+15 minutes');
        }

        $this->assertLessThan(10000, $calls);
    }
}
