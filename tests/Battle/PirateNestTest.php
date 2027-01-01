<?php

declare(strict_types=1);

namespace App\Tests\Battle;

use App\Battle\Command\AttackNestCommand;
use App\Battle\Exception\NestAttackRefusedException;
use App\Battle\Model\Battle;
use App\Battle\ValueObject\BattleStatus;
use App\Battle\ValueObject\NestAttackRefusal;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Fleet\Exception\FleetNotFoundException;
use App\Fleet\Model\Fleet;
use App\Fleet\ValueObject\FleetStatus;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\POI\Model\DebrisField;
use App\POI\Model\PirateNest;
use App\POI\ValueObject\NestStrength;
use App\POI\ValueObject\PoiId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Command\StartSalvageCommand;
use App\Ship\Model\Ship;
use App\Ship\Service\SalvageProcessor;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\Service\OuterClusterService;
use App\Tests\Integration\EnforcesForeignKeys;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;

/** T-074 */
final class PirateNestTest extends IntegrationTestCase
{
    use EnforcesForeignKeys;
    use NestWorld;

    private AdjustableClock $clock;
    private Player $player;
    private Planet $home;
    private SolarSystem $system;
    private PirateNest $nest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clock = self::getContainer()->get(AdjustableClock::class);
        $this->clock->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $this->home = $this->player->getPlanets()->first();
        $this->system = $this->home->getSolarSystem();
        $this->nest = $this->nestIn($this->system);
    }

    public function test_a_new_galaxy_has_two_weak_nests_one_at_home(): void
    {
        $weak = $this->nests(NestStrength::WEAK);

        self::assertCount(2, $weak);
        self::assertSame([], $this->nests(NestStrength::STRONG));
        self::assertCount(1, array_filter($weak, fn (PirateNest $nest): bool => $nest->getSolarSystem() === $this->system));
        self::assertSame([1500, 60], [NestStrength::WEAK->getHull(), NestStrength::WEAK->getDamage()]);
        self::assertSame([12000, 800], [NestStrength::STRONG->getHull(), NestStrength::STRONG->getDamage()]);
    }

    public function test_every_outer_system_has_one_strong_nest(): void
    {
        $outer = self::getContainer()->get(OuterClusterService::class)->open($this->player, $this->system, 3);

        self::assertCount(2, $this->nests(NestStrength::WEAK));
        self::assertCount(3, $this->nests(NestStrength::STRONG));
        foreach ($outer as $system) {
            self::assertSame(NestStrength::STRONG, $this->nestIn($system)->getStrength());
        }
    }

    public function test_a_frigate_beats_a_weak_nest_and_survives(): void
    {
        $fleet = $this->fleetAt($this->player, $this->home);

        $battle = $this->attack($fleet, $this->nest);

        self::assertSame(BattleStatus::ENDED_ATTACKER_WIN, $battle->getStatus());
        self::assertSame(8, $battle->getRounds());
        self::assertSame([], $battle->getAttackerLosses());
        $id = $battle->getId();
        $this->em->clear();
        $stored = $this->em->find(Battle::class, $id);
        self::assertSame((string) $this->nest->getId(), (string) $stored->getDefenderNest()->getId());
        self::assertCount(1, $this->em->find(Fleet::class, $fleet->getId())->getShips());
    }

    public function test_the_same_frigate_loses_against_a_strong_nest_and_leaves_its_scrap(): void
    {
        $this->enforceForeignKeys();
        [$outer] = self::getContainer()->get(OuterClusterService::class)->open($this->player, $this->system, 1);
        $fleet = $this->fleetAt($this->player, $outer);
        $fleetId = $fleet->getId();
        $nest = $this->nestIn($outer);
        $fields = $this->em->getRepository(DebrisField::class)->count([]);

        $battle = $this->attack($fleet, $nest);

        self::assertSame(BattleStatus::ENDED_DEFENDER_WIN, $battle->getStatus());
        self::assertCount(1, $battle->getAttackerLosses());
        self::assertNull($this->em->find(Fleet::class, $fleetId));
        self::assertSame($fields + 1, $this->em->getRepository(DebrisField::class)->count([]));
        self::assertSame(['debris_low' => 20, 'debris_medium' => 5], $battle->getDebrisField()?->getContents());
    }

    public function test_a_nest_has_its_full_hull_again_after_it_won(): void
    {
        [$outer] = self::getContainer()->get(OuterClusterService::class)->open($this->player, $this->system, 1);
        $nest = $this->nestIn($outer);

        // 5 Fregatten richten in 7 Runden 7000 Schaden an. Bliebe er, gewännen die nächsten 5.
        foreach ([1, 2] as $attempt) {
            $battle = $this->attack($this->fleetAt($this->player, $outer, ships: 5), $nest);
            self::assertSame([BattleStatus::ENDED_DEFENDER_WIN, 7], [$battle->getStatus(), $battle->getRounds()], 'Versuch ' . $attempt);
            self::assertCount(5, $battle->getAttackerLosses());
        }

        self::assertSame(BattleStatus::ENDED_ATTACKER_WIN, $this->attack($this->fleetAt($this->player, $outer, ships: 10), $nest)->getStatus());
    }

    public function test_a_defeated_nest_returns_after_three_to_five_days_with_a_full_hull(): void
    {
        $fleet = $this->fleetAt($this->player, $this->home);
        $this->attack($fleet, $this->nest);

        $returnsAt = $this->nest->getReturnsAt();
        self::assertGreaterThanOrEqual(new DateTimeImmutable('2030-01-04 12:00:00'), $returnsAt);
        self::assertLessThanOrEqual(new DateTimeImmutable('2030-01-06 12:00:00'), $returnsAt);

        $this->clock->reset($returnsAt->modify('-1 second'));
        $this->assertRefused(NestAttackRefusal::NOT_STANDING, $fleet, $this->nest);

        $this->clock->reset($returnsAt);
        $battle = $this->attack($fleet, $this->nest);
        self::assertSame([BattleStatus::ENDED_ATTACKER_WIN, 8], [$battle->getStatus(), $battle->getRounds()]);
    }

    public function test_the_return_time_varies(): void
    {
        $now = new DateTimeImmutable('2030-01-01 12:00:00');
        $seconds = [];
        for ($i = 0; $i < 50; ++$i) {
            $this->nest->defeat($now);
            $seconds[] = $this->nest->getReturnsAt()->getTimestamp() - $now->getTimestamp();
        }

        self::assertGreaterThanOrEqual(PirateNest::RETURN_MIN_SECONDS, min($seconds));
        self::assertLessThanOrEqual(PirateNest::RETURN_MAX_SECONDS, max($seconds));
        self::assertGreaterThan(1, count(array_unique($seconds)));
    }

    public function test_the_debris_can_be_salvaged(): void
    {
        $before = array_map(static fn (DebrisField $f): string => (string) $f->getId(), $this->em->getRepository(DebrisField::class)->findAll());
        $this->attack($this->fleetAt($this->player, $this->home), $this->nest);
        $new = array_values(array_filter($this->em->getRepository(DebrisField::class)->findAll(), static fn (DebrisField $f): bool => !in_array((string) $f->getId(), $before, true)));
        self::assertCount(1, $new);
        self::assertSame($this->system, $new[0]->getSolarSystem());
        self::assertSame(['iron_bar' => 300, 'steel' => 100, 'debris_low' => 30, 'debris_medium' => 5], $new[0]->getContents());
        $salvager = new Ship(ShipId::generate(), ShipType::SALVAGE, 0, 0, 0, 0, 1000);
        $salvager->setPlanet($this->home);
        $salvager->setFinishedAt(new DateTimeImmutable('2000-01-01'));
        $this->em->persist($salvager);
        $this->em->flush();
        $fieldId = $new[0]->getId();

        foreach ([[ResourceType::STEEL, '12:02:00', 100], [ResourceType::IRON_BAR, '12:10:00', 300], [ResourceType::DEBRIS_LOW, '12:12:00', 30], [ResourceType::DEBRIS_MEDIUM, '12:14:00', 5]] as [$type, $time, $amount]) {
            self::getContainer()->get(CommandBusInterface::class)->dispatch(new StartSalvageCommand($salvager->getId(), $fieldId, $type));
            $this->clock->reset(new DateTimeImmutable('2030-01-01 ' . $time));
            self::getContainer()->get(SalvageProcessor::class)->runTick();
            self::assertSame($amount, $salvager->getCargo()->getResource($type));
        }
        self::assertNull($this->em->find(DebrisField::class, $fieldId));
    }

    public function test_attacks_are_refused_with_a_reason_and_change_nothing(): void
    {
        $other = array_values(array_filter($this->nests(NestStrength::WEAK), fn (PirateNest $nest): bool => $nest !== $this->nest))[0];
        $frigate = $this->fleetAt($this->player, $this->home);
        $atOtherRim = $this->fleetAt($this->player, $other->getSolarSystem());
        $transporter = $this->fleetAt($this->player, $this->home, null);
        $empty = $this->fleetAt($this->player, $this->home, ships: 0);
        $flying = $this->fleetAt($this->player, $this->home);
        $flying->setStatus(FleetStatus::IN_TRANSIT);
        $this->em->flush();

        $this->assertRefused(NestAttackRefusal::NO_FLEET_IN_SYSTEM, $frigate, $other);
        $this->assertRefused(NestAttackRefusal::NO_FLEET_IN_SYSTEM, $atOtherRim, $this->nest);
        $this->assertRefused(NestAttackRefusal::IN_TRANSIT, $flying, $this->nest);
        $this->assertRefused(NestAttackRefusal::NO_WARSHIP, $transporter, $this->nest);
        $this->assertRefused(NestAttackRefusal::NO_WARSHIP, $empty, $this->nest);

        self::assertSame(BattleStatus::ENDED_ATTACKER_WIN, $this->attack($atOtherRim, $other)->getStatus());
    }

    public function test_a_foreign_fleet_and_an_unknown_nest_are_refused(): void
    {
        $stranger = new Player(PlayerId::generate());
        $this->em->persist($stranger);
        $foreign = $this->fleetAt($stranger, $this->home);
        $own = $this->fleetAt($this->player, $this->home);
        try {
            $this->attack($foreign, $this->nest);
            self::fail('Fremde Flotte hat angegriffen.');
        } catch (FleetNotFoundException) {
        }
        try {
            self::getContainer()->get(CommandBusInterface::class)->dispatch(new AttackNestCommand($this->player->getId(), $own->getId(), PoiId::generate()));
            self::fail('Ein unbekanntes Nest wurde angegriffen.');
        } catch (NestAttackRefusedException $e) {
            self::assertSame(NestAttackRefusal::UNKNOWN_NEST, $e->refusal);
        }
        self::assertSame(0, $this->em->getRepository(Battle::class)->count([]));
    }

    /** Handelsrouten, Kolonieflüge und Gründungen löschen Flotten selbst, ohne etwas von Kämpfen zu wissen. */
    public function test_any_fleet_can_be_removed_after_a_battle(): void
    {
        $this->enforceForeignKeys();
        $fleet = $this->fleetAt($this->player, $this->home);
        $battleId = $this->attack($fleet, $this->nest)->getId();
        $fleet->detachShip($fleet->getShips()->first());

        $this->em->remove($fleet);
        $this->em->flush();
        $this->em->clear();

        self::assertNull($this->em->find(Battle::class, $battleId)->getAttackerFleet());
    }

    private function attack(Fleet $fleet, PirateNest $nest): Battle
    {
        return self::getContainer()->get(CommandBusInterface::class)->dispatch(new AttackNestCommand($this->player->getId(), $fleet->getId(), $nest->getId()));
    }

    private function assertRefused(NestAttackRefusal $reason, Fleet $fleet, PirateNest $nest): void
    {
        $before = $this->dump();
        try {
            $this->attack($fleet, $nest);
            self::fail('Der Angriff wurde nicht abgelehnt.');
        } catch (NestAttackRefusedException $e) {
            self::assertSame($reason, $e->refusal);
        }
        $this->em->flush();
        self::assertSame($before, $this->dump());
    }

    /** @return list<mixed> */
    private function dump(): array
    {
        return array_map(fn (string $table): array => $this->em->getConnection()->fetchAllAssociative('SELECT * FROM ' . $table . ' ORDER BY id'), ['battles', 'pois', 'ships', 'fleets']);
    }
}
