<?php

namespace App\Tests\Entity;

use App\Entity\Alert;
use App\Entity\BorderReading;
use PHPUnit\Framework\TestCase;

class AlertTest extends TestCase
{
    public function testMorningAlertWatchesTheWayToGeneva(): void
    {
        $alert = (new Alert())->setWindowStart(new \DateTimeImmutable('07:00'));

        $this->assertSame(BorderReading::TO_GENEVA, $alert->getDirection());
    }

    public function testAfternoonAlertWatchesTheWayBackToFrance(): void
    {
        $alert = (new Alert())->setWindowStart(new \DateTimeImmutable('16:30'));

        $this->assertSame(BorderReading::TO_FRANCE, $alert->getDirection());
    }
}
