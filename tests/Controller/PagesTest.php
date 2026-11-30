<?php

namespace App\Tests\Controller;

use App\Entity\BorderReading;
use App\Tests\FakeApi;
use PHPUnit\Framework\Attributes\DataProvider;

class PagesTest extends AppTestCase
{
    protected function tearDown(): void
    {
        FakeApi::$trainsDown = false;

        parent::tearDown();
    }

    #[DataProvider('getPages')]
    public function testPageIsOpenToEveryone(string $url): void
    {
        $this->createReading(3);
        $this->client->request('GET', $url);

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('h1');
    }

    public static function getPages(): array
    {
        return [
            ['/'],
            ['/douanes'],
            ['/douanes/moillesulaz'],
            ['/douanes/moillesulaz?jour=9'],
            ['/trains'],
            ['/trains?gare=Lyon'],
            ['/methode'],
            ['/mentions-legales'],
            ['/confidentialite'],
            ['/connexion'],
            ['/inscription'],
            ['/mot-de-passe/oublie'],
        ];
    }

    public function testUnknownBorderIsNotFound(): void
    {
        $this->client->request('GET', '/douanes/inconnue');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testDashboardSaysWhenTrainsAreDown(): void
    {
        FakeApi::$trainsDown = true;
        $this->createReading(3);
        $this->client->request('GET', '/');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Horaires des trains indisponibles');
        $this->assertSelectorNotExists('.badge');
    }

    public function testDashboardShowsOldReading(): void
    {
        $this->createReading(12, '-2 hours');
        $this->client->request('GET', '/');

        $this->assertSelectorTextContains('.infos', 'Donnée ancienne');
        $this->assertSelectorTextNotContains('main', '+12 min');
    }

    public function testBordersAreSortedByDelayAndUseLatestReading(): void
    {
        $perly = $this->createBorder('Perly', 'perly');
        $this->createReading(1, '-20 minutes');
        $this->createReading(9);
        $this->createReading(2, 'now', $perly);

        $crawler = $this->client->request('GET', '/douanes');

        $this->assertSame(['Perly', 'Moillesulaz'], $crawler->filter('li.box h2')->each(fn ($node) => $node->text()));
        $this->assertSelectorTextContains('.tip', 'Perly, +2 min');
    }

    public function testCronNeedsToken(): void
    {
        $this->client->request('GET', '/cron/releve');
        $this->assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/cron/releve?token=faux');
        $this->assertResponseStatusCodeSame(403);
    }

    public function testCronRecordsOnceEveryTenMinutes(): void
    {
        $this->client->request('GET', '/cron/releve?token=jeton-de-test');
        $this->assertResponseIsSuccessful();
        $this->assertSame(['readings' => 1, 'alerts' => 0], json_decode($this->client->getResponse()->getContent(), true));

        $this->client->request('GET', '/cron/releve?token=jeton-de-test');
        $this->assertSame(0, json_decode($this->client->getResponse()->getContent(), true)['readings']);
        $this->assertSame(1, $this->entityManager->getRepository(BorderReading::class)->count());
    }
}
