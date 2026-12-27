<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** T-350: Abwerfen auf der Seite Schiffe. */
final class JettisonPageTest extends WebTestCase
{
    private KernelBrowser $client;
    private string $shipId;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $this->shipId = $this->addShip($player->getPlanets()->first());
    }

    public function test_the_default_is_everything_and_nothing_happens_before_the_confirmation(): void
    {
        $crawler = $this->client->request('GET', '/fleets');
        $form = $crawler->filter(sprintf('#jettison-%s [data-jettison-form="iron_bar"]', $this->shipId));
        self::assertSame('30', $form->filter('input[name="amount"]')->attr('value'));

        $question = $this->client->submit($form->form());

        self::assertStringContainsString('30 Eisenbarren', $question->filter('[data-question]')->text());
        self::assertSame(30, $this->aboard());

        $this->client->submit($question->filter('form[data-confirm]')->form());

        self::assertResponseRedirects('/fleets', 303);
        self::assertSame(0, $this->aboard());
        self::assertCount(0, $this->client->followRedirect()->filter('[data-jettison]'));
    }

    public function test_without_the_token_nothing_happens(): void
    {
        foreach ([[], ['_token' => 'falsch']] as $token) {
            $this->client->request('POST', "/ships/{$this->shipId}/jettison", [...$token, 'resource' => 'iron_bar', 'amount' => '5']);
            self::assertResponseStatusCodeSame(403);
        }
        self::assertSame(30, $this->aboard());
    }

    /** @return iterable<string, array{string, string}> */
    public static function badAmounts(): iterable
    {
        yield 'zu viel' => ['31', 'Zu wenig Eisenbarren an Bord'];
        yield 'null' => ['0', 'mindestens 1'];
        yield 'negativ' => ['-3', 'mindestens 1'];
        yield 'keine Zahl' => ['viel', 'mindestens 1'];
    }

    #[DataProvider('badAmounts')]
    public function test_a_bad_amount_is_refused_with_a_reason(string $amount, string $reason): void
    {
        $token = $this->client->request('GET', '/fleets')->filter('input[name="_token"]')->first()->attr('value');
        foreach (['GET', 'POST'] as $method) {
            $this->client->request($method, "/ships/{$this->shipId}/jettison", ['_token' => $token, 'resource' => 'iron_bar', 'amount' => $amount]);
            self::assertStringContainsString($reason, $this->client->followRedirect()->filter('[data-flash="error"]')->text());
        }
        self::assertSame(30, $this->aboard());
    }

    public function test_a_foreign_ship_is_not_found(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $stranger = new Player(PlayerId::generate());
        $planet = Planet::generatePlanet(PlanetId::generate());
        $stranger->claimPlanet($planet);
        self::getContainer()->get(DemoSession::class)->findPlayer()->getPlanets()->first()->getSolarSystem()->addPlanet($planet);
        $em->persist($stranger);
        $em->persist($planet);
        $foreign = $this->addShip($planet);
        $token = $this->client->request('GET', '/fleets')->filter('input[name="_token"]')->first()->attr('value');

        foreach (['GET', 'POST'] as $method) {
            $this->client->request($method, "/ships/$foreign/jettison", ['_token' => $token, 'resource' => 'iron_bar', 'amount' => '5']);
            self::assertResponseStatusCodeSame(404);
        }
    }

    private function addShip(Planet $planet): string
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 0, cargoVolumeCapacity: 200);
        $ship->setPlanet($planet);
        $ship->loadResourceCargo(ResourceType::IRON_BAR, 30);
        $em->persist($ship);
        $em->flush();

        return (string) $ship->getId();
    }

    private function aboard(): int
    {
        return self::getContainer()->get(EntityManagerInterface::class)->find(Ship::class, new ShipId($this->shipId))->getCargo()->getResource(ResourceType::IRON_BAR);
    }
}
