<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetType;
use App\Resource\ValueObject\ResourceType;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** T-338: Faktor am Versorger und Warnung vor Sauerstoffmangel auf der Statusseite. */
final class SupplyFactorPageTest extends WebTestCase
{
    /** @return iterable<string, array{PlanetType, list<string>}> */
    public static function factors(): iterable
    {
        yield 'desert' => [PlanetType::DESERT, ['25', '50', '75']];
        yield 'ice' => [PlanetType::ICE, ['100', '25', '50']];
        yield 'ocean' => [PlanetType::OCEAN, ['100', '100', '100']];
    }

    /** @param list<string> $expected */
    #[DataProvider('factors')]
    public function test_every_supplier_shows_the_factor_of_the_planet_built_or_not(PlanetType $type, array $expected): void
    {
        $planet = $this->show($type);

        $built = $planet->filter('[data-building] [data-supply-percent]');
        self::assertSame($expected, $built->each(static fn (Crawler $n): string => $n->attr('data-supply-percent')));
        self::assertSame('Ertrag hier: ' . $expected[0] . ' %', $built->first()->text());
        $options = ['water_reclaimer', 'agri_dome', 'atmospheric_processor'];
        self::assertSame($expected, array_map(
            static fn (string $option): string => $planet->filter(sprintf('[data-option="%s"] [data-supply-percent]', $option))->attr('data-supply-percent'),
            $options,
        ));
        self::assertCount(3, $planet->filter('[data-option] [data-supply-percent]'), 'nur Versorger');
    }

    public function test_it_warns_of_missing_oxygen_like_of_missing_water(): void
    {
        $planet = $this->show(PlanetType::GAS_GIANT);

        foreach (['water' => 'Wasser', 'oxygen' => 'Sauerstoff'] as $resource => $label) {
            $warnings = $planet->filter(sprintf('[data-supply-warning="%s"]', $resource));
            self::assertSame([
                sprintf('WARNUNG %s: Vorrat und Produktion reichen noch 0 Ticks.', $label),
                sprintf('WARNUNG %s: Die fertigen Versorger reichen nicht für die Wohnraum-Grenze.', $label),
            ], $warnings->each(static fn (Crawler $n): string => $n->text()));
        }
    }

    public function test_it_does_not_warn_of_oxygen_where_there_is_air(): void
    {
        self::assertCount(0, $this->show(PlanetType::OCEAN)->filter('[data-supply-warning="oxygen"]'));
    }

    /** Eine Kolonie mit je einem Versorger, 100 Einwohnern und leerem Lager. */
    private function show(PlanetType $type): Crawler
    {
        $client = static::createClient();
        $client->disableReboot();
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $planet = Planet::generatePlanet(PlanetId::generate(), $type);
        $player->getPlanets()->first()->getSolarSystem()->addPlanet($planet);
        $player->claimPlanet($planet);
        foreach ([BuildingType::HUB, BuildingType::WATER_RECLAIMER, BuildingType::AGRI_DOME, BuildingType::ATMOSPHERIC_PROCESSOR] as $building) {
            $planet->addBuilding(new Building(BuildingId::generate(), $building, 1));
        }
        $planet->getPopulation()->grow(100);
        foreach ([ResourceType::WATER, ResourceType::FOOD, ResourceType::OXYGEN] as $resource) {
            $planet->ensureResource($resource)->setAmount(0);
        }
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->persist($planet);
        $em->flush();

        $crawler = $client->request('GET', '/');
        self::assertResponseIsSuccessful();

        return $crawler->filter(sprintf('[data-planet="%s"]', $planet->getId()));
    }
}
