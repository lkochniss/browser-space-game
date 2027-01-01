<?php

declare(strict_types=1);

namespace App\Tests\Battle;

use App\Battle\Command\AttackNestCommand;
use App\Battle\Command\StartBattleCommand;
use App\Battle\Model\Battle;
use App\Battle\Service\WreckConfig;
use App\Battle\ValueObject\BattleStatus;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Fleet\Model\Fleet;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\POI\Model\DebrisField;
use App\POI\ValueObject\NestStrength;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipClass;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\Tests\Integration\EnforcesForeignKeys;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/** T-396: Was eine Schlacht hinterlässt. */
final class BattleDebrisTest extends IntegrationTestCase
{
    use EnforcesForeignKeys;
    use NestWorld;

    private Player $player;
    private Player $enemy;
    private Planet $home;
    private SolarSystem $system;

    protected function setUp(): void
    {
        parent::setUp();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $this->home = $this->player->getPlanets()->first();
        $this->system = $this->home->getSolarSystem();
        $this->enemy = new Player(PlayerId::generate());
        $this->em->persist($this->enemy);
        $this->em->flush();
        $this->enforceForeignKeys();
    }

    /** @return iterable<string, array{?ShipClass, array<string, int>}> */
    public static function scrap(): iterable
    {
        yield 'zivil' => [null, ['debris_low' => 10]];
        $families = [
            'frigate' => ['debris_low' => 20, 'debris_medium' => 5],
            'destroyer' => ['debris_low' => 30, 'debris_medium' => 15, 'debris_high' => 2],
            'cruiser' => ['debris_low' => 40, 'debris_medium' => 30, 'debris_high' => 8],
            'battleship' => ['debris_low' => 60, 'debris_medium' => 50, 'debris_high' => 20],
            'carrier' => ['debris_low' => 60, 'debris_medium' => 50, 'debris_high' => 25],
        ];
        foreach (ShipClass::cases() as $class) {
            yield $class->value => [$class, $families[$class->getFamily()]];
        }
    }

    /** @param array<string, int> $expected */
    #[DataProvider('scrap')]
    public function test_every_class_leaves_its_scrap(?ShipClass $class, array $expected): void
    {
        self::assertSame($expected, WreckConfig::scrapOf($class));
    }

    public function test_a_win_leaves_the_destroyed_enemy_ships_as_one_field(): void
    {
        $before = $this->fieldIds();
        $attacker = $this->fleetAt($this->player, $this->home, ShipClass::CARRIER_MK3, 2);
        $defender = $this->fleetAt($this->enemy, $this->home, ShipClass::CRUISER_MK1, 2);
        $this->addTransporter($defender);

        $battle = $this->battle($attacker, $defender);

        self::assertSame(BattleStatus::ENDED_ATTACKER_WIN, $battle->getStatus());
        $this->assertOnlyNewField($before, ['debris_low' => 90, 'debris_medium' => 60, 'debris_high' => 16]);
    }

    public function test_a_defeat_leaves_own_and_enemy_losses_in_one_field(): void
    {
        $before = $this->fieldIds();
        $attacker = $this->fleetAt($this->player, $this->home, ShipClass::DESTROYER_MK1, 2);
        $defender = $this->fleetAt($this->enemy, $this->home, ShipClass::CARRIER_MK3, 2);
        $this->addTransporter($defender);

        $battle = $this->battle($attacker, $defender);

        self::assertSame(BattleStatus::ENDED_DEFENDER_WIN, $battle->getStatus());
        // Zwei Zerstörer und der Transporter des Siegers.
        $this->assertOnlyNewField($before, ['debris_low' => 70, 'debris_medium' => 30, 'debris_high' => 4]);
    }

    public function test_a_draw_leaves_the_losses_too(): void
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->setOrbit(9);
        $this->system->addPlanet($planet);
        $this->enemy->claimPlanet($planet);
        $turret = new Building(BuildingId::generate(), BuildingType::DEFENSE_TURRET, 1);
        $turret->restoreFullHp();
        $planet->addBuilding($turret);
        $this->em->persist($planet);
        $before = $this->fieldIds();
        $attacker = $this->fleetAt($this->player, $this->home, ShipClass::CARRIER_MK3);
        $this->addTransporter($attacker);

        $battle = self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new StartBattleCommand($attacker->getId(), null, $planet->getId()));

        self::assertSame(BattleStatus::DRAW, $battle->getStatus());
        self::assertCount(1, $battle->getAttackerLosses());
        $this->assertOnlyNewField($before, ['debris_low' => 10]);
    }

    public function test_a_battle_without_losses_leaves_no_field(): void
    {
        $planet = Planet::generatePlanet(PlanetId::generate());
        $planet->setOrbit(9);
        $this->system->addPlanet($planet);
        $this->enemy->claimPlanet($planet);
        $this->em->persist($planet);
        $before = $this->fieldIds();

        $battle = self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new StartBattleCommand($this->fleetAt($this->player, $this->home)->getId(), null, $planet->getId()));

        self::assertSame(BattleStatus::DRAW, $battle->getStatus());
        self::assertNull($battle->getDebrisField());
        self::assertSame($before, $this->fieldIds());
    }

    /** @return iterable<string, array{NestStrength, array<string, int>}> */
    public static function nestFields(): iterable
    {
        yield 'schwach' => [NestStrength::WEAK, ['iron_bar' => 300, 'steel' => 100, 'debris_low' => 40, 'debris_medium' => 5]];
        yield 'stark' => [NestStrength::STRONG, ['iron_bar' => 3000, 'steel' => 1500, 'debris_low' => 210, 'debris_medium' => 100, 'debris_high' => 40]];
    }

    /** @param array<string, int> $expected samt dem verlorenen Transporter */
    #[DataProvider('nestFields')]
    public function test_a_beaten_nest_leaves_loot_scrap_and_own_losses_in_exactly_one_field(NestStrength $strength, array $expected): void
    {
        $nest = $this->nestIn($this->system);
        $this->em->getConnection()->executeStatement('UPDATE pois SET nest_strength = ? WHERE id = ?', [$strength->value, (string) $nest->getId()]);
        $this->em->refresh($nest);
        $before = $this->fieldIds();
        $fleet = $this->fleetAt($this->player, $this->home, $strength === NestStrength::WEAK ? ShipClass::FRIGATE_MK1 : ShipClass::CARRIER_MK3);
        $this->addTransporter($fleet);

        $battle = self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new AttackNestCommand($this->player->getId(), $fleet->getId(), $nest->getId()));

        self::assertSame(BattleStatus::ENDED_ATTACKER_WIN, $battle->getStatus());
        self::assertCount(1, $battle->getAttackerLosses());
        $this->assertOnlyNewField($before, $expected);
    }

    private function battle(Fleet $attacker, Fleet $defender): Battle
    {
        return self::getContainer()->get(CommandBusInterface::class)->dispatch(new StartBattleCommand($attacker->getId(), $defender->getId()));
    }

    private function addTransporter(Fleet $fleet): void
    {
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 0, 0, 0, 0, 50);
        $ship->setPlanet($this->home);
        $ship->setFinishedAt(new DateTimeImmutable('2000-01-01'));
        $this->em->persist($ship);
        $fleet->attachShip($ship);
        $this->em->flush();
    }

    /** @return list<string> */
    private function fieldIds(): array
    {
        $ids = array_map(static fn (DebrisField $f): string => (string) $f->getId(), $this->em->getRepository(DebrisField::class)->findAll());
        sort($ids);

        return $ids;
    }

    /**
     * @param list<string>       $before
     * @param array<string, int> $contents
     */
    private function assertOnlyNewField(array $before, array $contents): void
    {
        $systemId = (string) $this->system->getId();
        $this->em->clear();
        $new = array_values(array_filter(
            $this->em->getRepository(DebrisField::class)->findAll(),
            static fn (DebrisField $f): bool => !in_array((string) $f->getId(), $before, true),
        ));
        self::assertCount(1, $new);
        self::assertSame($systemId, (string) $new[0]->getSolarSystem()->getId());
        self::assertEquals($contents, $new[0]->getContents());
    }
}
