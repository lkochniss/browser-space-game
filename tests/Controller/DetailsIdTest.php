<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * T-334 AC1: Jeder Aufklapp-Bereich trägt eine stabile, eindeutige Kennung.
 *
 * Zwei eigene Planeten mit je zwei ausbaubaren Gebäuden und zwei Schiffen: Kennungen je Art, je Planet
 * statt je Gebäude oder je Schiff statt je Planet fielen als doppelt oder unerwartet auf.
 */
final class DetailsIdTest extends WebTestCase
{
    private KernelBrowser $client;

    /** @var list<string> */
    private array $planetIds = [];

    /** @var list<string> */
    private array $buildingIds = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();

        $home = $player->getPlanets()->first();
        $system = SolarSystem::generate(SolarSystemId::generate());
        $second = Planet::generatePlanet(PlanetId::generate());
        $system->addPlanet($second);
        $player->claimPlanet($second);
        $this->em()->persist($system);
        $this->em()->persist($second);

        foreach ([$home, $second] as $planet) {
            $this->planetIds[] = (string) $planet->getId();
            foreach ([BuildingType::RESEARCH_LAB, BuildingType::SHIPYARD] as $type) {
                $building = new Building(BuildingId::generate(), $type, 1);
                $building->setFinishedAt(new DateTimeImmutable('2000-01-01 00:00:00 UTC'));
                $planet->addBuilding($building, new DateTimeImmutable('2000-01-01 00:00:00 UTC'));
                $this->em()->persist($building);
            }
            // Die Heimat bringt eigene Gebäude vom Spielstart mit, auch die sind ausbaubar.
            foreach ($planet->getBuildings() as $building) {
                $this->buildingIds[] = (string) $building->getId();
            }
            $planet->ensureResource(ResourceType::IRON_ORE)->setAmount(100);
            foreach ([1, 2] as $ignored) {
                $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 0, 0, 0, 0, 200);
                $ship->setPlanet($planet);
                $this->em()->persist($ship);
            }
        }
        $this->em()->flush();
    }

    /** @return iterable<string, array{string}> */
    public static function pages(): iterable
    {
        yield 'Status' => ['/'];
        yield 'Forschung' => ['/research'];
        yield 'Schiffe' => ['/fleets'];
        yield 'Galaxie' => ['/galaxy'];
    }

    #[DataProvider('pages')]
    public function test_every_details_has_an_id_that_is_unique_on_the_page(string $url): void
    {
        $crawler = $this->page($url);

        $all = $crawler->filter('[id]')->each(static fn (Crawler $e): string => $e->attr('id'));
        foreach ($this->detailsIds($crawler) as $id) {
            self::assertNotSame('', $id, 'Ein <details> ohne Kennung auf ' . $url);
            self::assertCount(1, array_keys($all, $id, true), 'Kennung doppelt: ' . $id);
        }
        // Ohne den Controller würde die Kennung nichts merken.
        self::assertCount(1, $crawler->filter('main[data-controller~="remember"]'));
    }

    public function test_status_ids_are_built_from_planet_and_building(): void
    {
        $expected = [
            ...array_map(static fn (string $id): string => 'build-' . $id, $this->planetIds),
            ...array_map(static fn (string $id): string => 'upgrade-' . $id, $this->buildingIds),
            ...array_map(static fn (string $id): string => 'demolish-' . $id, $this->buildingIds),
            ...array_map(static fn (string $id): string => 'limits-' . $id, $this->planetIds),
            ...array_map(static fn (string $id): string => 'shares-' . $id, $this->planetIds),
            ...array_map(static fn (string $id): string => 'discard-' . $id, $this->planetIds),
            'goals',
            'new-game',
        ];

        self::assertEqualsCanonicalizing($expected, $this->detailsIds($this->page('/')));
        self::assertEqualsCanonicalizing($expected, $this->detailsIds($this->page('/')), 'Kennung nach Neuladen anders');
    }

    public function test_fleet_ids_are_built_from_the_planet(): void
    {
        $expected = [
            ...array_map(static fn (string $id): string => 'cargo-' . $id, $this->planetIds),
            ...array_map(static fn (string $id): string => 'ship-build-' . $id, $this->planetIds),
        ];

        self::assertEqualsCanonicalizing($expected, $this->detailsIds($this->page('/fleets')));
        self::assertEqualsCanonicalizing($expected, $this->detailsIds($this->page('/fleets')), 'Kennung nach Neuladen anders');
    }

    private function page(string $url): Crawler
    {
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    /** @return list<string> */
    private function detailsIds(Crawler $crawler): array
    {
        return $crawler->filter('details')->each(static fn (Crawler $d): string => (string) $d->attr('id'));
    }

    private function em(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
