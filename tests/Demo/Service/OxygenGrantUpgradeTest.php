<?php

declare(strict_types=1);

namespace App\Tests\Demo\Service;

use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Fleet\Service\FleetArrivalService;
use App\Planet\Command\ColonizePlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Resource\Model\Resource;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\TimeAdvanceService;
use DateTimeImmutable;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261227000006;
use Psr\Log\NullLogger;

/**
 * T-338: Ein Spielstand von vor dem Sauerstoffverbrauch bekommt genau einmal Sauerstoff für 192 Ticks.
 */
final class OxygenGrantUpgradeTest extends IntegrationTestCase
{
    private DemoSession $session;
    private AdjustableClock $clock;
    private Player $player;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->session = self::getContainer()->get(DemoSession::class);
        $this->player = $this->session->getOrCreatePlayer();
    }

    public function test_colonies_without_air_get_oxygen_for_192_ticks_once(): void
    {
        $colonies = $this->colonies();
        $this->makeOld();

        self::assertNotNull($this->session->findPlayer());

        // 200 Einwohner Grenze: 20 je Tick, auch über das Lager (3333) hinaus.
        self::assertSame($expected = [
            'desert' => 7 + 3840, 'ice' => 3840, 'volcanic' => 3840, 'barren' => 3840, 'gas_giant' => 3840, 'terran' => 0, 'ocean' => 0,
        ], $this->oxygenOf($colonies));
        self::assertSame(3840, $this->em->find(Planet::class, $colonies['ice'])->getOxygenGrant());
        self::assertNull($this->em->find(Planet::class, $colonies['ocean'])->getOxygenGrant());
        $free = $this->em->getRepository(Planet::class)->findBy(['player' => null]);
        self::assertNotSame([], $free);
        self::assertSame(0, array_sum(array_map(static fn (Planet $p): int => $p->getResourceAmount(ResourceType::OXYGEN), $free)));

        $this->em->clear();
        self::assertNotNull($this->session->findPlayer());
        self::assertSame($expected, $this->oxygenOf($colonies));

        // Verbraucht ist verbraucht: auch ein leerer Bestand wird nicht wieder aufgefüllt.
        $this->em->find(Planet::class, $colonies['ice'])->getResource(ResourceType::OXYGEN)->setAmount(0);
        $this->em->flush();
        $this->em->clear();
        self::assertNotNull($this->session->findPlayer());
        self::assertSame(0, $this->oxygenOf($colonies)['ice']);
    }

    public function test_the_grant_lasts_a_full_colony_for_192_ticks(): void
    {
        $id = $this->colonies()['gas_giant'];
        $colony = $this->em->find(Planet::class, $id);
        $colony->getPopulation()->grow(200);
        foreach ([ResourceType::WATER, ResourceType::FOOD] as $type) {
            $colony->ensureResource($type)->setAmount(10_000);
        }
        $playerId = $this->player->getId();
        $this->makeOld();
        $this->session->findPlayer();
        $time = self::getContainer()->get(TimeAdvanceService::class);

        $time->advance($playerId, 192 * 900);
        self::assertSame([200, 0], [$this->people($id), $this->oxygenOf([$id])[0]]);

        $time->advance($playerId, 900);
        self::assertSame(198, $this->people($id));
    }

    public function test_a_new_game_gets_no_grant(): void
    {
        $colonies = $this->colonies();
        $this->em->clear();

        self::assertNotNull($this->session->findPlayer());

        self::assertSame(7, array_sum($this->oxygenOf($colonies)));
    }

    /** Sonst gründete es ohne Sauerstoff: beim Abflug war er noch nicht nötig. */
    public function test_a_colony_ship_on_its_way_gets_the_oxygen_of_its_settlers_once(): void
    {
        [$shipId, $targetId] = $this->shipToIceWithoutOxygen();
        $this->makeOld();

        self::assertNotNull($this->session->findPlayer());
        $this->em->clear();
        self::assertNotNull($this->session->findPlayer());

        $ship = $this->em->find(Ship::class, $shipId);
        self::assertSame(1920, $ship->getColonySupply(ResourceType::OXYGEN));
        $this->clock->reset($ship->getFleet()->getArrivedAt());
        self::getContainer()->get(FleetArrivalService::class)->resolveArrivedFleets();
        self::assertNotNull($this->em->find(Planet::class, $targetId)->getPlayer());
        self::assertSame([1920], $this->oxygenOf([$targetId]));
    }

    public function test_the_migration_grants_the_same_and_can_be_undone(): void
    {
        require_once dirname(__DIR__, 3) . '/migrations/Version20261227000006.php';
        // Zuerst der Start, die Kolonien belegen das ganze Planeten-Limit.
        [$shipId] = $this->shipToIceWithoutOxygen();
        $colonies = $this->colonies();
        $this->makeOld();
        $connection = $this->em->getConnection();
        $migration = new Version20261227000006($connection, new NullLogger());

        $this->apply($migration->up(...));
        $migration->postUp(new Schema());

        self::assertSame([
            'desert' => 7 + 3840, 'ice' => 3840, 'volcanic' => 3840, 'barren' => 3840, 'gas_giant' => 3840, 'terran' => 0, 'ocean' => 0,
        ], $this->oxygenOf($colonies));
        self::assertSame(3840, $this->em->find(Planet::class, $colonies['ice'])->getOxygenGrant());
        $ship = $this->em->find(Ship::class, $shipId);
        self::assertSame(1920, $ship->getColonySupply(ResourceType::OXYGEN));
        self::assertSame(960, $ship->getColonySupply(ResourceType::WATER));

        $this->apply($migration->down(...));
        self::assertNotContains('oxygen_grant', array_column($connection->fetchAllAssociative('PRAGMA table_info(planets)'), 'name'));
    }

    /** @return array<string, PlanetId> eine Kolonie je Typ mit Grenze 200, nur die Wüste hat schon Sauerstoff (7) */
    private function colonies(): array
    {
        $ids = [];
        foreach ([PlanetType::DESERT, PlanetType::ICE, PlanetType::VOLCANIC, PlanetType::BARREN, PlanetType::GAS_GIANT, PlanetType::TERRAN, PlanetType::OCEAN] as $type) {
            $planet = Planet::generatePlanet(PlanetId::generate(), $type);
            $planet->getPopulation()->setCap(200);
            $this->player->getPlanets()->first()->getSolarSystem()->addPlanet($planet);
            $this->player->claimPlanet($planet);
            if ($type === PlanetType::DESERT) {
                $planet->addResource(Resource::generateWithAmount(ResourceType::OXYGEN, 7));
            }
            $this->em->persist($planet);
            $ids[$type->value] = $planet->getId();
        }
        $this->em->flush();

        return $ids;
    }

    /** @return array{ShipId, PlanetId} */
    private function shipToIceWithoutOxygen(): array
    {
        $home = $this->player->getPlanets()->first();
        foreach (['water' => 3000, 'food' => 3000, 'oxygen' => 2500, 'iron_ore' => 900, 'coal' => 100] as $resource => $amount) {
            $home->ensureResource(ResourceType::from($resource))->setAmount($amount);
        }
        $target = Planet::generatePlanet(PlanetId::generate(), PlanetType::ICE);
        $home->getSolarSystem()->addPlanet($target);
        $this->em->persist($target);
        $ship = new Ship(ShipId::generate(), ShipType::COLONY_SHIP, 0);
        $ship->setPlanet($home);
        $this->em->persist($ship);
        $this->em->flush();
        self::getContainer()->get(CommandBusInterface::class)->dispatch(new ColonizePlanetCommand($ship->getId(), $target->getId()));
        $ship->setColonySupply(ResourceType::OXYGEN, 0);
        $this->em->flush();

        return [$ship->getId(), $target->getId()];
    }

    private function makeOld(): void
    {
        $this->em->flush();
        $this->em->clear();
        $this->em->getConnection()->executeStatement('ALTER TABLE planets DROP COLUMN oxygen_grant');
    }

    /**
     * @param array<PlanetId> $ids
     *
     * @return array<int>
     */
    private function oxygenOf(array $ids): array
    {
        return array_map(fn (PlanetId $id): int => $this->em->find(Planet::class, $id)->getResourceAmount(ResourceType::OXYGEN), $ids);
    }

    private function people(PlanetId $id): int
    {
        return $this->em->find(Planet::class, $id)->getPopulation()->getTotal();
    }

    /** @param \Closure(Schema): void $change */
    private function apply(\Closure $change): void
    {
        $connection = $this->em->getConnection();
        $manager = $connection->createSchemaManager();
        $from = $manager->introspectSchema();
        $to = clone $from;
        $change($to);
        $diff = $manager->createComparator()->compareSchemas($from, $to);
        foreach ($connection->getDatabasePlatform()->getAlterSchemaSQL($diff) as $sql) {
            $connection->executeStatement($sql);
        }
    }
}
