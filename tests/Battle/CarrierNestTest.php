<?php

declare(strict_types=1);

namespace App\Tests\Battle;

use App\Battle\Command\AttackNestCommand;
use App\Battle\Model\Battle;
use App\Battle\Service\BattleRandomizer;
use App\Battle\ValueObject\BattleStatus;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Crew\Model\Crew;
use App\Crew\ValueObject\CrewId;
use App\Crew\ValueObject\CrewStatus;
use App\Crew\ValueObject\CrewType;
use App\Demo\Service\DemoSession;
use App\Fleet\Model\Fleet;
use App\Player\Model\Player;
use App\POI\Model\DebrisField;
use App\POI\Model\PirateNest;
use App\POI\ValueObject\NestStrength;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipClass;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;

/** T-398: Ein Träger Mk I gegen ein starkes Nest (Hülle 12000, 800 Schaden je Runde). */
final class CarrierNestTest extends IntegrationTestCase
{
    use NestWorld;

    private Player $player;
    private Fleet $fleet;
    private Crew $captain;
    private PirateNest $nest;

    protected function setUp(): void
    {
        parent::setUp();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
    }

    private function prepare(): void
    {
        $this->player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $home = $this->player->getPlanets()->first();
        $this->nest = $this->nestIn($home->getSolarSystem());
        $this->em->getConnection()->executeStatement('UPDATE pois SET nest_strength = ? WHERE id = ?', [NestStrength::STRONG->value, (string) $this->nest->getId()]);
        $this->em->refresh($this->nest);
        $this->fleet = $this->fleetAt($this->player, $home, ShipClass::CARRIER_MK1);
        $this->captain = new Crew(CrewId::generate(), $this->player, CrewType::CAPTAIN, CrewStatus::IDLE);
        $this->captain->assignToShip($this->fleet->getShips()->first());
        $this->em->persist($this->captain);
        $this->em->flush();
    }

    public function test_an_intact_carrier_beats_the_strong_nest_and_keeps_the_damage(): void
    {
        $this->prepare();
        $before = $this->fields();

        $battle = $this->attack();

        // 12000 / 1800 = 7 Runden, in jeder 800 Schaden: 8000 - 5600.
        self::assertSame(BattleStatus::ENDED_ATTACKER_WIN, $battle->getStatus());
        self::assertSame([], $battle->getAttackerLosses());
        $ship = $this->em->getRepository(Ship::class)->findAll()[0];
        self::assertSame(2400, $ship->getHullDamagedTo(new DateTimeImmutable('2030-01-01 12:00:00')));
        self::assertEquals(
            ['iron_bar' => 3000, 'steel' => 1500, 'debris_low' => 200, 'debris_medium' => 100, 'debris_high' => 40],
            $this->newField($before)->getContents(),
        );
    }

    /** @return iterable<string, array{int, bool}> Wurf unter 70: die Rettungskapsel eines Trägers kommt durch */
    public static function rolls(): iterable
    {
        yield 'Wurf 69 überlebt' => [69, true];
        yield 'Wurf 70 stirbt' => [70, false];
    }

    #[DataProvider('rolls')]
    public function test_a_lost_carrier_leaves_carrier_scrap_and_rolls_the_carrier_pod(int $roll, bool $survives): void
    {
        $randomizer = $this->createStub(BattleRandomizer::class);
        $randomizer->method('roll')->willReturn($roll);
        self::getContainer()->set(BattleRandomizer::class, $randomizer);
        $this->prepare();
        // Angeschlagen: die zweite Runde zerstört ihn, das Nest steht noch.
        $this->fleet->getShips()->first()->setBattleCurrentHp(1600);
        $this->em->flush();
        $before = $this->fields();

        $battle = $this->attack();

        self::assertSame(BattleStatus::ENDED_DEFENDER_WIN, $battle->getStatus());
        self::assertCount(1, $battle->getAttackerLosses());
        self::assertSame(0, $this->em->getRepository(Ship::class)->count([]));
        self::assertSame($survives ? CrewStatus::IDLE : CrewStatus::DEAD, $this->captain->getStatus());
        self::assertNull($this->captain->getAssignedShip());
        self::assertEquals(['debris_low' => 60, 'debris_medium' => 50, 'debris_high' => 25], $this->newField($before)->getContents());
    }

    private function attack(): Battle
    {
        return self::getContainer()->get(CommandBusInterface::class)
            ->dispatch(new AttackNestCommand($this->player->getId(), $this->fleet->getId(), $this->nest->getId()));
    }

    /** @return list<DebrisField> */
    private function fields(): array
    {
        return $this->em->getRepository(DebrisField::class)->findAll();
    }

    /** @param list<DebrisField> $before */
    private function newField(array $before): DebrisField
    {
        $new = array_values(array_filter($this->fields(), static fn (DebrisField $f): bool => !in_array($f, $before, true)));
        self::assertCount(1, $new);

        return $new[0];
    }
}
