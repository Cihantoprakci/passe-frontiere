<?php

namespace App\Tests\Controller;

use App\Service\TripCookie;
use App\Tests\FakeApi;
use Symfony\Component\BrowserKit\Cookie;

class TripTest extends AppTestCase
{
    private const FROM = ['from' => 'Annemasse, Place Deffaugt', 'fromRef' => '46.194475,6.236725,1402658'];

    private const TO = ['to' => 'Genève, Rive', 'toRef' => '46.201000,6.151000,8587057'];

    protected function tearDown(): void
    {
        FakeApi::$trainsDown = false;
        parent::tearDown();
    }

    public function testShowsTheFormFirst(): void
    {
        $this->client->request('GET', '/trajet');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('.trip-form');
        $this->assertSelectorNotExists('.trips');
    }

    public function testComparesTransportAndCar(): void
    {
        $this->search(self::FROM + self::TO);
        $this->assertResponseRedirects('/trajet#trajets');
        $this->client->followRedirect();

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.trip__tag--best', 'Conseillé');
        $this->assertSelectorTextContains('.step__title', 'L1');
        $this->assertSelectorCount(2, '.mode');
        $this->assertAnySelectorTextContains('.mode', '5 min');
        $this->assertAnySelectorTextContains('.mode', 'Par Moillesulaz');
        $this->assertStringContainsString('no-store', $this->client->getResponse()->headers->get('Cache-Control'));
    }

    public function testAddressesStayOutOfTheUrlAndTheSearchIsKept(): void
    {
        $this->search(self::FROM + self::TO);

        $this->assertStringNotContainsString('Deffaugt', $this->client->getResponse()->headers->get('Location'));
        $this->assertTrue($this->client->getCookieJar()->get(TripCookie::NAME)->isHttpOnly());

        $this->client->request('GET', '/trajet');
        $this->assertInputValueSame('from', 'Annemasse, Place Deffaugt');
        $this->assertInputValueSame('toRef', '46.201000,6.151000,8587057');
    }

    public function testTheSearchCanBeErased(): void
    {
        $this->search(self::FROM + self::TO);
        $this->client->followRedirect();
        $this->client->submitForm('Effacer');

        $this->assertResponseRedirects('/trajet');
        $this->assertNull($this->client->getCookieJar()->get(TripCookie::NAME));
    }

    public function testTextWithoutChoiceTakesTheFirstPlace(): void
    {
        $this->search(['from' => 'deffaugt', 'fromRef' => ''] + self::TO);
        $this->client->followRedirect();

        $this->assertInputValueSame('from', 'Annemasse, Place Deffaugt');
    }

    public function testUnknownPlaceKeepsWhatWasTyped(): void
    {
        $this->search(self::FROM + ['to' => 'xyz', 'toRef' => '']);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('.flash--error', 'Arrivée introuvable');
        $this->assertInputValueSame('to', 'xyz');
    }

    public function testArrivalTimeIsKept(): void
    {
        $time = (new \DateTimeImmutable('tomorrow 08:30'))->format('Y-m-d\TH:i');
        $this->search(self::FROM + self::TO + ['mode' => 'arriver', 'time' => $time]);
        $this->client->followRedirect();

        $this->assertSelectorTextContains('#trajets-titre', 'Arriver avant 8 h 30');
        $this->assertInputValueSame('time', $time);
    }

    public function testSaysWhenTimetablesAreDown(): void
    {
        FakeApi::$trainsDown = true;
        $this->search(self::FROM + self::TO);
        $this->client->followRedirect();

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.tip--warning', 'Les horaires ne répondent pas');
        $this->assertSelectorTextContains('.trips', 'En voiture');
    }

    public function testBrokenCookieIsIgnored(): void
    {
        $this->client->getCookieJar()->set(new Cookie(TripCookie::NAME, '{"de":"Paris","deRef":"48.85,2.35"}'));
        $this->client->request('GET', '/trajet');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('.trips');
    }

    public function testSuggestsPlaces(): void
    {
        $this->client->request('POST', '/lieux', ['texte' => 'deffaugt']);

        $this->assertResponseIsSuccessful();
        $this->assertSame(
            [['name' => 'Annemasse, Place Deffaugt', 'ref' => '46.194475,6.236725,1402658', 'kind' => 'tram']],
            json_decode($this->client->getResponse()->getContent(), true),
        );
    }

    private function search(array $fields): void
    {
        $this->client->request('POST', '/trajet', $fields + ['mode' => 'maintenant', 'time' => '']);
    }
}
