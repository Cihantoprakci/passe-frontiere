<?php

namespace App\Tests\Service;

use App\Entity\Border;
use App\Entity\BorderReading;
use App\Repository\BorderReadingRepository;
use App\Repository\BorderRepository;
use App\Service\BorderReadingRecorder;
use App\Service\MeasureSchedule;
use App\Service\TomTomClient;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

class BorderReadingRecorderTest extends TestCase
{
    public function testRecordsOneReadingPerBorderAndDirection(): void
    {
        $moillesulaz = (new Border())->setName('Moillesulaz');
        $bardonnex = (new Border())->setName('Bardonnex');

        $repository = $this->createStub(BorderRepository::class);
        $repository->method('findActive')->willReturn([$moillesulaz, $bardonnex]);

        $tomTom = $this->createMock(TomTomClient::class);
        $tomTom->expects($this->exactly(4))
            ->method('getTravelTimes')
            ->willReturnCallback(fn (Border $border, string $direction) => $direction === BorderReading::TO_GENEVA
                ? ['travel' => 540, 'freeFlow' => 120, 'length' => 4000]
                : ['travel' => 300, 'freeFlow' => 120, 'length' => 4000]);

        $saved = [];
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->exactly(4))
            ->method('persist')
            ->willReturnCallback(function (BorderReading $reading) use (&$saved) {
                $saved[] = $reading;
            });
        $entityManager->expects($this->once())->method('flush');

        $recorder = $this->createRecorder($repository, $tomTom, $entityManager);

        $this->assertSame(4, $recorder->recordAll());
        $this->assertSame($moillesulaz, $saved[0]->getBorder());
        $this->assertSame(BorderReading::TO_GENEVA, $saved[0]->getDirection());
        $this->assertSame(420, $saved[0]->getDelaySeconds());
        $this->assertSame(7, $saved[0]->getDelayMinutes());
        $this->assertSame(BorderReading::TO_FRANCE, $saved[1]->getDirection());
        $this->assertSame(180, $saved[1]->getDelaySeconds());
    }

    public function testSkipsBorderWhenTomTomFails(): void
    {
        $repository = $this->createStub(BorderRepository::class);
        $repository->method('findActive')->willReturn([new Border()]);

        $tomTom = $this->createStub(TomTomClient::class);
        $tomTom->method('getTravelTimes')->willReturn(null);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('persist');

        $this->assertSame(0, $this->createRecorder($repository, $tomTom, $entityManager)->recordAll());
    }

    public function testDelayIsNeverNegative(): void
    {
        $repository = $this->createStub(BorderRepository::class);
        $repository->method('findActive')->willReturn([new Border()]);

        $tomTom = $this->createStub(TomTomClient::class);
        $tomTom->method('getTravelTimes')->willReturn(['travel' => 100, 'freeFlow' => 130, 'length' => 4000]);

        $saved = null;
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('persist')->willReturnCallback(function (BorderReading $reading) use (&$saved) {
            $saved = $reading;
        });

        $this->createRecorder($repository, $tomTom, $entityManager)->recordAll();

        $this->assertSame(0, $saved->getDelaySeconds());
    }

    public function testDoesNothingWhenLastMeasureIsRecent(): void
    {
        $repository = $this->createStub(BorderRepository::class);
        $repository->method('findActive')->willReturn([new Border()]);

        $readings = $this->createStub(BorderReadingRepository::class);
        $readings->method('findLastMeasureDate')->willReturn(new \DateTimeImmutable('-5 minutes'));

        $tomTom = $this->createMock(TomTomClient::class);
        $tomTom->expects($this->never())->method('getTravelTimes');

        $recorder = new BorderReadingRecorder($repository, $readings, $tomTom, $this->createSchedule(), $this->createStub(EntityManagerInterface::class));

        $this->assertSame(0, $recorder->recordAll());
    }

    public function testDoesNothingWhenNoDirectionIsDue(): void
    {
        $repository = $this->createStub(BorderRepository::class);
        $repository->method('findActive')->willReturn([new Border()]);

        $tomTom = $this->createMock(TomTomClient::class);
        $tomTom->expects($this->never())->method('getTravelTimes');

        $recorder = new BorderReadingRecorder($repository, $this->createStub(BorderReadingRepository::class), $tomTom, $this->createSchedule([]), $this->createStub(EntityManagerInterface::class));

        $this->assertSame(0, $recorder->recordAll());
    }

    private function createRecorder(BorderRepository $repository, TomTomClient $tomTom, EntityManagerInterface $entityManager): BorderReadingRecorder
    {
        return new BorderReadingRecorder($repository, $this->createStub(BorderReadingRepository::class), $tomTom, $this->createSchedule(), $entityManager);
    }

    private function createSchedule(array $directions = [BorderReading::TO_GENEVA, BorderReading::TO_FRANCE]): MeasureSchedule
    {
        $schedule = $this->createStub(MeasureSchedule::class);
        $schedule->method('getDirectionsDue')->willReturn($directions);

        return $schedule;
    }
}
