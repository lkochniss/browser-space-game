<?php

declare(strict_types=1);

namespace App\Tests\Ship\Command;

use App\Common\Interface\CommandBusInterface;
use App\GameState\Service\RefusalText;
use App\POI\Model\SpaceStation;
use App\POI\ValueObject\PoiId;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Resource\Model\Resource;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Command\LoadCargoCommand;
use App\Ship\Exception\LoadNotAtOwnStockException;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-291: Laden geht nur auf eigenen Planeten und Stationen.
 *
 * Jede Quelle hat genug Waren und Menschen: ohne die Besitzprüfung gelingt das Laden.
 */
final class LoadCargoOwnershipTest extends IntegrationTestCase
{
    private const STOCK = 100;
    private const PEOPLE = 40;

    private CommandBusInterface $bus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
    }

    /** @return iterable<string, array{string, array<string, int>, int}> */
    public static function refusedLoads(): iterable
    {
        foreach (['foreign planet', 'free planet', 'foreign station', 'ownerless station'] as $place) {
            yield "goods from $place" => [$place, [ResourceType::IRON_ORE->value => 10], 0];
            yield "people from $place" => [$place, [], 5];
            yield "goods and people from $place" => [$place, [ResourceType::IRON_ORE->value => 10], 5];
        }
    }

    /** @param array<string, int> $resources */
    #[DataProvider('refusedLoads')]
    public function test_load_outside_own_stock_is_refused_and_changes_no_row(string $place, array $resources, int $popCount): void
    {
        $ship = $this->seedShipAt($place);
        $before = $this->snapshot();

        try {
            $this->bus->dispatch(new LoadCargoCommand($ship->getId(), $resources, $popCount));
            self::fail("Loading at $place must be refused");
        } catch (LoadNotAtOwnStockException $e) {
            $text = self::getContainer()->get(RefusalText::class)->for($e);
            self::assertStringEndsWith(
                ' liegt an keinem deiner Planeten und an keiner deiner Raumstationen. Laden geht nur dort.',
                $text,
            );
        }

        // Ein Flush danach darf keine vorher geänderten Objekte nachschreiben.
        $this->em->flush();
        self::assertSame($before, $this->snapshot());
    }

    /** @return iterable<string, array{string}> */
    public static function ownPlaces(): iterable
    {
        // Der zweite Planet ist nicht der Heimatplanet der Besatzung.
        yield 'home planet' => ['home planet'];
        yield 'second own planet' => ['second own planet'];
        yield 'own station' => ['own station'];
    }

    #[DataProvider('ownPlaces')]
    public function test_load_from_own_stock_moves_goods_and_people(string $place): void
    {
        $ship = $this->seedShipAt($place);

        $this->bus->dispatch(new LoadCargoCommand($ship->getId(), [ResourceType::IRON_ORE->value => 10], 5));

        $this->em->clear();
        $reloaded = $this->em->find(Ship::class, $ship->getId());
        self::assertSame(10, $reloaded->getCargo()->getResource(ResourceType::IRON_ORE));
        self::assertSame(5, $reloaded->getCargo()->getPopCount());

        $station = $reloaded->getStation();
        if ($station !== null) {
            self::assertSame(self::STOCK - 10, $station->getStorage()->getResource(ResourceType::IRON_ORE));
            self::assertSame(self::PEOPLE - 5, $station->getPopulationOnStation());

            return;
        }
        $planet = $reloaded->getPlanet();
        self::assertSame(self::STOCK - 10, $planet->getResourceAmount(ResourceType::IRON_ORE));
        self::assertSame(5, $planet->getPopulation()->getAssigned());
    }

    private function seedShipAt(string $place): Ship
    {
        $player = new Player(PlayerId::generate());
        $other = new Player(PlayerId::generate());
        $system = new SolarSystem(SolarSystemId::generate(), 'Sol-Test');
        $home = $this->stockedPlanet($system);
        $player->claimPlanet($home);

        $ship = new Ship(
            id: ShipId::generate(),
            type: ShipType::TRANSPORT_SMALL,
            populationAssigned: 0,
            cargoVolumeCapacity: 1000,
        );
        // Der erste Planet macht das Schiff zu dem von $player.
        $ship->setPlanet($home);

        $station = null;
        switch ($place) {
            case 'home planet':
                break;
            case 'second own planet':
                $second = $this->stockedPlanet($system);
                $player->claimPlanet($second);
                $ship->setPlanet($second);
                break;
            case 'foreign planet':
                $foreign = $this->stockedPlanet($system);
                $other->claimPlanet($foreign);
                $ship->setPlanet($foreign);
                break;
            case 'free planet':
                $ship->setPlanet($this->stockedPlanet($system));
                break;
            default:
                $station = new SpaceStation(
                    id: PoiId::generate(),
                    solarSystem: $system,
                    owner: $place === 'own station' ? $player : $other,
                    name: 'Test-Station',
                    populationOnStation: self::PEOPLE,
                    storageCapacity: 100000,
                );
                if ($place === 'ownerless station') {
                    $station->setOwner(null);
                }
                $station->getStorage()->loadResource(ResourceType::IRON_ORE, self::STOCK);
                $system->addPoi($station);
                $ship->setStation($station);
        }

        $this->em->persist($system);
        $this->em->persist($player);
        $this->em->persist($other);
        if ($station !== null) {
            $this->em->persist($station);
        }
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    private function stockedPlanet(SolarSystem $system): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        foreach ($planet->getResources() as $resource) {
            self::assertNotSame(ResourceType::IRON_ORE, $resource->getType(), 'Start stock would hide the expected amount');
        }
        $planet->addResource(Resource::generateWithAmount(ResourceType::IRON_ORE, self::STOCK));
        $planet->getPopulation()->grow(self::PEOPLE);
        $system->addPlanet($planet);

        return $planet;
    }

    /**
     * Alle Zeilen aller Tabellen.
     *
     * @return array<string, list<string>>
     */
    private function snapshot(): array
    {
        $connection = $this->em->getConnection();
        $rows = [];
        foreach ($connection->createSchemaManager()->listTableNames() as $table) {
            $lines = array_map(
                static fn (array $row): string => serialize($row),
                $connection->fetchAllAssociative('SELECT * FROM ' . $table),
            );
            sort($lines);
            $rows[$table] = $lines;
        }
        ksort($rows);

        return $rows;
    }
}
