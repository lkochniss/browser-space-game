<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Building\ValueObject\BuildingType;
use App\Common\Service\AdjustableClock;
use App\Crew\Model\Crew;
use App\Crew\ValueObject\CrewId;
use App\Crew\ValueObject\CrewStatus;
use App\Crew\ValueObject\CrewType;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\POI\Model\PirateNest;
use App\POI\ValueObject\NestStrength;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipClass;
use App\Tests\Battle\NestWorld;
use App\Tests\Governor\GovernedColonies;
use App\Tick\Service\TimeAdvanceService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** T-074: Piratennester auf der Galaxieseite und der Weg zur ersten Fregatte. */
final class NestPageTest extends WebTestCase
{
    use GovernedColonies;
    use NestWorld;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Player $player;
    private Planet $home;
    private PirateNest $nest;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $this->home = $this->player->getPlanets()->first();
        $this->nest = $this->nestIn($this->home->getSolarSystem());
    }

    public function test_only_nests_of_explored_systems_are_shown_with_strength_and_reason(): void
    {
        $nests = $this->client->request('GET', '/galaxy')->filter('[data-nest]');

        self::assertSame([(string) $this->nest->getId()], $nests->each(static fn (Crawler $c): string => $c->attr('data-nest')));
        self::assertSame('schwach, Hülle 1500, Schaden 60 je Runde', $nests->filter('[data-strength]')->text());
        self::assertSame('standing', $nests->attr('data-state'));
        self::assertStringContainsString('Keine deiner Flotten', $nests->filter('[data-blocker]')->text());
        self::assertCount(0, $nests->filter('form'));
    }

    public function test_a_win_reports_the_field_and_the_nest_counts_down(): void
    {
        $this->fleetAt($this->player, $this->home);

        $crawler = $this->attack();

        self::assertStringContainsString('Trümmerfeld mit 300 Eisenbarren, 100 Stahl, 30 Trümmer (gering), 5 Trümmer (mittel). Keine Verluste.', $crawler->filter('[data-flash="success"]')->text());
        $nest = $crawler->filter('[data-nest]');
        self::assertSame('defeated', $nest->attr('data-state'));
        self::assertMatchesRegularExpression('/zurück in (7[2-9]|[89]\d|1[01]\d|120) h/u', $nest->filter('[data-returns]')->text());
        self::assertStringContainsString('300 Eisenbarren, 100 Stahl, 30 Trümmer (gering), 5 Trümmer (mittel)', $crawler->filter('[data-fields]')->text());
    }

    public function test_a_loss_names_the_ship_and_its_captain(): void
    {
        $fleet = $this->fleetAt($this->player, $this->home);
        $captain = new Crew(CrewId::generate(), $this->player, CrewType::CAPTAIN, CrewStatus::IDLE);
        $captain->assignToShip($fleet->getShips()->first());
        $this->em->persist($captain);
        $this->em->flush();
        $this->em->getConnection()->executeStatement('UPDATE pois SET nest_strength = ? WHERE id = ?', [NestStrength::STRONG->value, (string) $this->nest->getId()]);
        $this->em->clear();

        $crawler = $this->attack();

        self::assertCount(0, $crawler->filter('[data-flash="success"]'));
        self::assertMatchesRegularExpression('/Niederlage: .* Übrig bleibt ein Trümmerfeld mit 20 Trümmer \(gering\), 5 Trümmer \(mittel\)\. Verloren: Fregatte Mk I #\w{4} \(Captain #\w{4} (ist tot|hat überlebt und ist wieder frei)\)\./u', $crawler->filter('[data-flash="info"]')->text());
        self::assertSame('standing', $crawler->filter('[data-nest]')->attr('data-state'));
    }

    public function test_refusals_and_foreign_ids(): void
    {
        $token = $this->client->request('GET', '/crew')->filter('input[name="_token"]')->first()->attr('value');
        $url = sprintf('/galaxy/nests/%s/attack', $this->nest->getId());
        $transporter = $this->fleetAt($this->player, $this->home, null);
        $stranger = new Player(PlayerId::generate());
        $this->em->persist($stranger);
        $foreign = $this->fleetAt($stranger, $this->home);
        $hidden = array_values(array_filter($this->nests(NestStrength::WEAK), fn (PirateNest $nest): bool => $nest !== $this->nest))[0];

        $this->client->request('POST', $url, ['_token' => $token, 'fleet' => (string) $transporter->getId()]);
        self::assertStringContainsString('kein Kampfschiff', $this->client->followRedirect()->filter('[data-flash="error"]')->text());
        $this->client->request('POST', $url, ['_token' => $token, 'fleet' => (string) $foreign->getId()]);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', $url, ['_token' => $token, 'fleet' => 'x']);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', sprintf('/galaxy/nests/%s/attack', $hidden->getId()), ['_token' => $token, 'fleet' => (string) $transporter->getId()]);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', $url, ['fleet' => (string) $transporter->getId()]);
        self::assertResponseStatusCodeSame(403);
    }

    public function test_the_way_to_the_first_frigate_needs_no_console(): void
    {
        $this->home->getPopulation()->grow(150);
        foreach ([BuildingType::ACADEMY, BuildingType::OFFICER_QUARTERS, BuildingType::SHIPYARD] as $type) {
            $this->built($this->home, $type);
        }
        foreach ([ResourceType::STEEL, ResourceType::IRON_BAR, ResourceType::WATER, ResourceType::FOOD, ResourceType::OXYGEN] as $type) {
            $this->home->ensureResource($type)->setAmount(600);
        }
        $this->em->flush();
        self::assertStringContainsString('freien Captain', $this->frigate()->filter('[data-blocker]')->text());

        $this->client->submit($this->client->request('GET', '/crew')->filter('[data-train-captain] form')->form());
        self::assertResponseRedirects('/crew', 303);
        self::assertStringContainsString('Captain', $this->client->followRedirect()->filter('[data-flash="success"]')->text());
        $this->advance(3600);

        self::assertCount(0, $this->frigate()->filter('[data-blocker]'));
        $this->client->submit($this->frigate()->filter('form')->form());
        self::assertStringContainsString('Fregatte Mk I', $this->client->followRedirect()->filter('[data-flash="success"]')->text());
        $ship = $this->em->getRepository(Ship::class)->findAll()[0];
        self::assertSame(ShipClass::FRIGATE_MK1, $ship->getShipClass());
        self::assertSame($ship, $this->em->getRepository(Crew::class)->findAll()[0]->getAssignedShip());
    }

    private function frigate(): Crawler
    {
        return $this->client->request('GET', '/fleets')->filter('[data-option="frigate_mk1"]');
    }

    private function attack(): Crawler
    {
        $this->client->submit($this->client->request('GET', '/galaxy')->filter('[data-attack-form]')->form());
        self::assertResponseRedirects('/galaxy', 303);

        return $this->client->followRedirect();
    }

    private function advance(int $seconds): void
    {
        self::getContainer()->get(TimeAdvanceService::class)->advance($this->player->getId(), $seconds);
    }
}
