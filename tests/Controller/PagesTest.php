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
            ['/douanes/moillesulaz?sens=france'],
            ['/douanes?sens=france'],
            ['/douanes?sens=inconnu'],
            ['/trains'],
            ['/trains?gare=Lyon'],
            ['/trains?sens=france'],
            ['/?sens=france'],
            ['/?sens=inconnu'],
            ['/methode'],
            ['/mentions-legales'],
            ['/confidentialite'],
            ['/connexion'],
            ['/inscription'],
            ['/mot-de-passe/oublie'],
            ['/mon-trajet'],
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
        $this->client->request('GET', '/?sens=geneve');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Horaires des trains indisponibles');
        $this->assertSelectorNotExists('.badge');
    }

    public function testDashboardShowsOldReading(): void
    {
        $this->createReading(12, '-2 hours');
        $this->client->request('GET', '/?sens=geneve');

        $this->assertSelectorTextContains('.infos', 'Donnée ancienne');
        $this->assertSelectorTextNotContains('main', '+12 min');
    }

    public function testDashboardShowsTheWayToGeneva(): void
    {
        $this->createReading(4);
        $this->createReading(17, 'now', null, BorderReading::TO_FRANCE);

        $this->client->request('GET', '/?sens=geneve');

        $this->assertSelectorTextContains('.hero__text', 'Annemasse vers Genève-Cornavin');
        $this->assertSelectorTextContains('.hero__text .mode--car', '+4 min à Moillesulaz');
        $this->assertSelectorTextContains('nav.days [aria-current]', 'Aller');
    }

    public function testDashboardShowsTheWayHome(): void
    {
        $this->createReading(4);
        $this->createReading(17, 'now', null, BorderReading::TO_FRANCE);

        $this->client->request('GET', '/?sens=france');

        $this->assertSelectorTextContains('.hero__text', 'Genève-Cornavin vers Annemasse');
        $this->assertSelectorTextContains('.hero__text .mode--car', '+17 min à Moillesulaz');
        $this->assertSelectorTextContains('nav.days [aria-current]', 'Retour');
    }

    // Sur téléphone, la réponse et les 2 temps tiennent dans le premier écran, une seule fois.
    public function testFirstScreenGivesTheAnswerWithBothTimes(): void
    {
        $this->createReading(4);

        $this->client->request('GET', '/?sens=geneve');

        $this->assertSelectorTextContains('.hero__text h1', 'prenez');
        $this->assertSelectorTextContains('.hero__text .mode--train', 'min');
        $this->assertSelectorTextContains('.hero__text .mode--car', 'min');
        $this->assertSelectorTextContains('.hero__text .mode--selected', 'Plus rapide');
        $this->assertSelectorCount(1, '.mode--car');
    }

    public function testBordersAreSortedByDelayAndUseLatestReading(): void
    {
        $perly = $this->createBorder('Perly', 'perly');
        $this->createReading(1, '-20 minutes');
        $this->createReading(9);
        $this->createReading(2, 'now', $perly);

        $crawler = $this->client->request('GET', '/douanes?sens=geneve');

        $this->assertSame(['Perly', 'Moillesulaz'], $crawler->filter('li.box h2')->each(fn ($node) => $node->text()));
        $this->assertSelectorTextContains('.tip', 'Perly, +2 min');
    }

    public function testBordersShowTheChosenDirection(): void
    {
        $this->createReading(4);
        $this->createReading(17, 'now', null, BorderReading::TO_FRANCE);

        $this->client->request('GET', '/douanes?sens=france');

        $this->assertSelectorTextContains('.tip', 'La plus rapide vers la France');
        $this->assertSelectorTextContains('.tip', 'Moillesulaz, +17 min');
        $this->assertSelectorTextContains('li.box .medium-number', '+17 min');
        $this->assertSelectorTextContains('li.box p.muted:last-of-type', 'Vers Genève');
        $this->assertSelectorTextContains('li.box p.muted:last-of-type', '+4 min');
    }

    public function testOldReadingsWithoutDirectionAreIgnored(): void
    {
        $this->createReading(25, 'now', null, null);

        $this->client->request('GET', '/douanes?sens=geneve');
        $this->assertSelectorTextNotContains('main', '+25 min');
        $this->assertSelectorTextContains('li.box', 'Pas encore de relevé vers Genève');

        $this->client->request('GET', '/');
        $this->assertSelectorTextNotContains('main', '+25 min');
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
        $this->assertSame(BorderReading::TO_GENEVA, $this->entityManager->getRepository(BorderReading::class)->findOneBy([])->getDirection());
    }
}
