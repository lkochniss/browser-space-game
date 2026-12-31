<?php

declare(strict_types=1);

namespace App\Tests\Ship\Command;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Crew\Command\StartCrewTrainingCommand;
use App\Crew\Model\Crew;
use App\Crew\Repository\CrewRepository;
use App\Crew\Service\CrewTrainingCompletionService;
use App\Crew\ValueObject\CrewStatus;
use App\Crew\ValueObject\CrewType;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Resource\Model\Resource;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Research\Model\PlayerResearch;
use App\Ship\Command\BuildShipCommand;
use App\Ship\Exception\InsufficientPopulationException;
use App\Ship\Exception\InsufficientResourcesException;
use App\Ship\Exception\MissingCaptainException;
use App\Ship\Exception\MissingShipyardLevelException;
use App\Ship\Exception\ShipClassResearchNotMetException;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\PropulsionType;
use App\Ship\ValueObject\ShipClass;
use App\Ship\ValueObject\ShipType;
use App\Tests\Integration\IntegrationTestCase;

/**
 * T-102 Combat-Schiff-Bau via ShipClass-Parameter. Validiert Shipyard-Level,
 * Mark-Research und Captain-Verfügbarkeit zusätzlich zu Resources + Pop.
 */
final class BuildCombatShipTest extends IntegrationTestCase
{
    private CommandBusInterface $bus;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
    }

    public function test_frigate_mk1_builds_with_shipyard_l1_captain_and_resources(): void
    {
        $planet = $this->seedCombatPlanet(shipyardLevel: 1, withCaptain: true);

        $ship = $this->bus->dispatch(new BuildShipCommand(
            planetId: $planet->getId(),
            shipClass: ShipClass::FRIGATE_MK1,
        ));

        self::assertInstanceOf(Ship::class, $ship);
        self::assertSame(ShipClass::FRIGATE_MK1, $ship->getShipClass());
        self::assertTrue($ship->isCombatShip());
        self::assertSame(30, $ship->getEscapePodSurvivalChance());
    }

    public function test_destroyer_mk1_requires_shipyard_l3(): void
    {
        $planet = $this->seedCombatPlanet(shipyardLevel: 1, withCaptain: true);

        $this->expectException(MissingShipyardLevelException::class);
        $this->bus->dispatch(new BuildShipCommand(
            planetId: $planet->getId(),
            shipClass: ShipClass::DESTROYER_MK1,
        ));
    }

    public function test_combat_ship_without_captain_throws(): void
    {
        $planet = $this->seedCombatPlanet(shipyardLevel: 1, withCaptain: false);

        $this->expectException(MissingCaptainException::class);
        $this->bus->dispatch(new BuildShipCommand(
            planetId: $planet->getId(),
            shipClass: ShipClass::FRIGATE_MK1,
        ));
    }

    public function test_frigate_mk2_requires_research(): void
    {
        $planet = $this->seedCombatPlanet(shipyardLevel: 1, withCaptain: true);

        $this->expectException(ShipClassResearchNotMetException::class);
        $this->bus->dispatch(new BuildShipCommand(
            planetId: $planet->getId(),
            shipClass: ShipClass::FRIGATE_MK2,
        ));
    }

    public function test_frigate_mk2_builds_when_research_granted(): void
    {
        $planet = $this->seedCombatPlanet(shipyardLevel: 1, withCaptain: true);
        $this->em->persist(PlayerResearch::generate($planet->getPlayer(), 'frigate_mk2', 1));
        $this->em->flush();

        $ship = $this->bus->dispatch(new BuildShipCommand(
            planetId: $planet->getId(),
            shipClass: ShipClass::FRIGATE_MK2,
        ));

        self::assertSame(ShipClass::FRIGATE_MK2, $ship->getShipClass());
    }

    public function test_combat_ship_keeps_ship_type_generic(): void
    {
        $planet = $this->seedCombatPlanet(shipyardLevel: 1, withCaptain: true);

        $ship = $this->bus->dispatch(new BuildShipCommand(
            planetId: $planet->getId(),
            shipClass: ShipClass::FRIGATE_MK1,
        ));

        self::assertSame(ShipType::GENERIC, $ship->getType());
    }

    public function test_one_captain_does_not_allow_a_second_combat_ship(): void
    {
        $planet = $this->seedCombatPlanet(shipyardLevel: 1, withCaptain: true);
        $this->buildFrigate($planet);

        $this->expectException(MissingCaptainException::class);
        $this->buildFrigate($planet);
    }

    public function test_every_combat_ship_binds_its_own_captain(): void
    {
        $planet = $this->seedCombatPlanet(shipyardLevel: 1, withCaptain: true);
        $this->provisionIdleCaptain($planet->getPlayer());

        $first = $this->buildFrigate($planet);
        $second = $this->buildFrigate($planet);

        $crew = self::getContainer()->get(CrewRepository::class);
        $firstCaptain = $crew->findByAssignedShip($first);
        $secondCaptain = $crew->findByAssignedShip($second);
        self::assertNotNull($firstCaptain);
        self::assertNotNull($secondCaptain);
        self::assertFalse($firstCaptain->getId()->equals($secondCaptain->getId()));
    }

    public function test_idle_governor_is_no_captain(): void
    {
        $planet = $this->seedCombatPlanet(shipyardLevel: 1, withCaptain: true);
        $this->buildFrigate($planet);
        $this->provisionIdleCrew($planet->getPlayer(), CrewType::GOVERNOR);

        $this->expectException(MissingCaptainException::class);
        $this->buildFrigate($planet);
    }

    public function test_refused_build_keeps_the_captain_idle_and_the_stock(): void
    {
        $planet = $this->seedCombatPlanet(shipyardLevel: 1, withCaptain: true);
        $player = $planet->getPlayer();
        $steel = $planet->getResourceAmount(ResourceType::STEEL);
        $free = $planet->getPopulation()->getFree();

        foreach ([ShipClass::DESTROYER_MK1, ShipClass::FRIGATE_MK2] as $refused) {
            try {
                $this->bus->dispatch(new BuildShipCommand(planetId: $planet->getId(), shipClass: $refused));
                self::fail('Bau hätte abgelehnt werden müssen.');
            } catch (MissingShipyardLevelException|ShipClassResearchNotMetException) {
            }
        }

        self::assertSame($steel, $planet->getResourceAmount(ResourceType::STEEL));
        self::assertSame($free, $planet->getPopulation()->getFree());
        self::assertCount(1, self::getContainer()->get(CrewRepository::class)->findIdleByPlayer($player));
        self::assertSame(0, $this->em->getRepository(Ship::class)->count([]));
    }

    public function test_missing_captain_changes_nothing(): void
    {
        $planet = $this->seedCombatPlanet(shipyardLevel: 1, withCaptain: true);
        $player = $planet->getPlayer();
        $first = $this->buildFrigate($planet);
        $this->provisionIdleCrew($player, CrewType::GOVERNOR);
        $crew = self::getContainer()->get(CrewRepository::class);
        $captain = $crew->findByAssignedShip($first);
        [$governor] = $crew->findIdleByPlayer($player);
        $before = $this->snapshot($planet);

        try {
            $this->buildFrigate($planet);
            self::fail('Bau hätte abgelehnt werden müssen.');
        } catch (MissingCaptainException) {
        }

        self::assertSame($before, $this->snapshot($planet));
        self::assertSame($first, $captain->getAssignedShip());
        self::assertSame(CrewStatus::IDLE, $governor->getStatus());
        self::assertNull($governor->getAssignedShip());
    }

    public function test_missing_resources_leave_the_free_captain_idle(): void
    {
        $planet = $this->seedCombatPlanet(shipyardLevel: 1, withCaptain: true);
        // Steel reicht, IronBar (zweiter Posten, 200 nötig) nicht: fällt auch bei Teilabbuchung auf.
        $ledger = self::getContainer()->get(StockLedger::class);
        $ledger->debit($planet, ResourceType::IRON_BAR, $planet->getResourceAmount(ResourceType::IRON_BAR) - 199);
        $this->em->flush();

        $this->assertRefusedWithFreeCaptain($planet, InsufficientResourcesException::class);
    }

    public function test_missing_population_leaves_the_free_captain_idle(): void
    {
        $planet = $this->seedCombatPlanet(shipyardLevel: 1, withCaptain: true);
        // 29 frei, 30 nötig: Rohstoffe reichen, nur die Bevölkerung fehlt.
        $ledger = self::getContainer()->get(StockLedger::class);
        $ledger->bindPopulation($planet, $planet->getPopulation()->getFree() - 29);
        $this->em->flush();

        $this->assertRefusedWithFreeCaptain($planet, InsufficientPopulationException::class);
    }

    /** @param class-string<\Throwable> $expected */
    private function assertRefusedWithFreeCaptain(Planet $planet, string $expected): void
    {
        $captain = self::getContainer()->get(CrewRepository::class)->findIdleCaptain($planet->getPlayer());
        self::assertInstanceOf(Crew::class, $captain);
        $before = $this->snapshot($planet);

        $thrown = null;
        try {
            $this->buildFrigate($planet);
        } catch (\DomainException $e) {
            $thrown = $e;
        }

        self::assertInstanceOf($expected, $thrown);
        self::assertSame($before, $this->snapshot($planet));
        self::assertSame(CrewStatus::IDLE, $captain->getStatus());
        self::assertNull($captain->getAssignedShip());
    }

    /** @return array<string,int> */
    private function snapshot(Planet $planet): array
    {
        return [
            'steel' => $planet->getResourceAmount(ResourceType::STEEL),
            'ironBar' => $planet->getResourceAmount(ResourceType::IRON_BAR),
            'freePopulation' => $planet->getPopulation()->getFree(),
            'ships' => $this->em->getRepository(Ship::class)->count([]),
            'shipsBuilt' => $planet->getPlayer()->getStatsShipsBuilt(),
        ];
    }

    private function buildFrigate(Planet $planet): Ship
    {
        return $this->bus->dispatch(new BuildShipCommand(
            planetId: $planet->getId(),
            shipClass: ShipClass::FRIGATE_MK1,
        ));
    }

    private function seedCombatPlanet(int $shipyardLevel, bool $withCaptain): Planet
    {
        $player = new Player(PlayerId::generate());
        $planet = Planet::generatePlanet(PlanetId::generate());
        $player->claimPlanet($planet);

        // Genug Resources + Pop für FRIGATE_MK1 (500 Steel, 200 IronBar, 30 Pop)
        $planet->addResource(Resource::generateWithAmount(ResourceType::STEEL, 10000));
        $planet->addResource(Resource::generateWithAmount(ResourceType::IRON_BAR, 5000));
        $planet->addResource(Resource::generateWithAmount(ResourceType::CHIP, 1000));
        $planet->addResource(Resource::generateWithAmount(ResourceType::COMPOSITE, 500));
        $planet->addResource(Resource::generateWithAmount(ResourceType::HULL_PLATE, 200));
        $planet->getPopulation()->grow(500);

        if ($shipyardLevel > 0) {
            $planet->addBuilding(new Building(
                BuildingId::generate(),
                BuildingType::SHIPYARD,
                $shipyardLevel,
            ));
        }
        // Academy + Officer-Quarters für Captain-Provisioning
        if ($withCaptain) {
            $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::ACADEMY, 1));
            $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::OFFICER_QUARTERS, 1));
        }

        $this->em->persist($player);
        $this->em->flush();

        if ($withCaptain) {
            $this->provisionIdleCaptain($player);
        }

        return $planet;
    }

    private function provisionIdleCaptain(Player $player): void
    {
        $this->provisionIdleCrew($player, CrewType::CAPTAIN);
    }

    private function provisionIdleCrew(Player $player, CrewType $type): void
    {
        $this->bus->dispatch(new StartCrewTrainingCommand($player->getId(), $type));
        // Advance clock past training duration + tick.
        $clock = self::getContainer()->get(\App\Common\Service\AdjustableClock::class);
        $clock->advance(new \DateInterval('PT4H'));
        self::getContainer()->get(CrewTrainingCompletionService::class)->runTick();
    }
}
