<?php

declare(strict_types=1);

namespace App\Tests\Stargate;

use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\GameState\Service\PlayerStatusService;
use App\GameState\Service\RefusalText;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Stargate\Exception\StargateRefusedException;
use App\Stargate\Service\StargateStageConfig;
use App\Stargate\ValueObject\StargateRefusal;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;

/** T-279: Beginnen, Einliefern, Pausieren. */
final class StargateStageTest extends IntegrationTestCase
{
    use StargateWorld;

    protected function setUp(): void
    {
        parent::setUp();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $this->home = $this->player->getPlanets()->first();
    }

    // --- AC 1 ----------------------------------------------------------------

    public function test_stage_one_needs_two_planets_and_refuses_in_german_without_changing_anything(): void
    {
        $this->grant($this->home, ResourceType::STEEL, 1500);

        $this->assertRefused(1, StargateRefusal::NOT_ENOUGH_PLANETS, 'Stufe 1 des Sternentors braucht mindestens 2 eigene Planeten, du hast 1.');
        self::assertNull($this->gate());
        $this->tick();
        self::assertSame(1500, $this->home->getResourceAmount(ResourceType::STEEL));

        $this->secondPlanet();
        self::assertSame(1, $this->start(1)->getRunningStage());
    }

    public function test_every_stage_needs_the_one_before_it(): void
    {
        $this->secondPlanet();
        $this->assertRefused(2, StargateRefusal::PREVIOUS_STAGE_OPEN, 'Zuerst muss Stufe 1 des Sternentors fertig sein.');
        self::assertNull($this->gate());

        // Auch eine begonnene Stufe 1 reicht nicht.
        $this->start(1);
        $this->assertRefused(2, StargateRefusal::PREVIOUS_STAGE_OPEN, 'Zuerst muss Stufe 1 des Sternentors fertig sein.');
        $this->assertRefused(1, StargateRefusal::ALREADY_STARTED, 'Stufe 1 des Sternentors ist schon begonnen.');
        self::assertSame(1, $this->gate()->getRunningStage());

        $this->grant($this->home, ResourceType::STEEL, 1000);
        $this->tick();
        self::assertSame(1, $this->gate()->getCompletedStages());
        self::assertNull($this->gate()->getRunningStage());

        $this->assertRefused(3, StargateRefusal::PREVIOUS_STAGE_OPEN, 'Zuerst muss Stufe 2 des Sternentors fertig sein.');
        $this->assertRefused(1, StargateRefusal::ALREADY_DONE, 'Stufe 1 des Sternentors ist schon fertig.');
        $this->assertRefused(4, StargateRefusal::PREVIOUS_STAGE_OPEN, 'Zuerst muss Stufe 3 des Sternentors fertig sein.');
        $this->assertRefused(5, StargateRefusal::UNKNOWN_STAGE, 'Diese Stufe hat das Sternentor nicht.');
        self::assertNull($this->gate()->getRunningStage());

        $this->completeUpTo(3);
    }

    // --- AC 2 ----------------------------------------------------------------

    public function test_each_tick_takes_at_most_what_is_missing_from_the_home_planet_only(): void
    {
        $colony = $this->secondPlanet();
        $this->grant($colony, ResourceType::STEEL, 5000);
        $docked = $this->shipWithSteel(400);
        $this->start(1);
        $this->grant($this->home, ResourceType::STEEL, 300);

        $this->tick();

        self::assertSame(0, $this->home->getResourceAmount(ResourceType::STEEL));
        self::assertSame(300, $this->gate()->getDelivered(ResourceType::STEEL));
        self::assertSame(1, $this->gate()->getRunningStage());
        $this->tick();
        self::assertSame(300, $this->gate()->getDelivered(ResourceType::STEEL));
        self::assertSame(5000, $colony->getResourceAmount(ResourceType::STEEL));
        self::assertSame(400, $docked->getCargo()->getResource(ResourceType::STEEL));

        $this->grant($this->home, ResourceType::STEEL, 900);
        $this->tick();

        self::assertSame(1, $this->gate()->getCompletedStages());
        self::assertSame(200, $this->home->getResourceAmount(ResourceType::STEEL), 'genau 700 fehlten');
        self::assertSame(5000, $colony->getResourceAmount(ResourceType::STEEL));
        self::assertSame(400, $docked->getCargo()->getResource(ResourceType::STEEL));
        $this->tick();
        self::assertSame(200, $this->home->getResourceAmount(ResourceType::STEEL), 'ein fertiges Tor nimmt nichts mehr');
    }

    public function test_the_next_stage_starts_empty_and_takes_only_its_own_good(): void
    {
        $this->secondPlanet();
        $this->completeUpTo(1);
        $this->grant($this->home, ResourceType::STEEL, 700);
        $this->grant($this->home, ResourceType::HULL_PLATE, 250);
        $this->grant($this->home, ResourceType::SHIELD_MODULE, 90);
        $this->start(2);
        self::assertSame(0, $this->gate()->getDelivered(ResourceType::HULL_PLATE));

        $this->tick();

        self::assertSame(2, $this->gate()->getCompletedStages());
        self::assertSame(
            [700, 50, 90],
            [$this->home->getResourceAmount(ResourceType::STEEL), $this->home->getResourceAmount(ResourceType::HULL_PLATE), $this->home->getResourceAmount(ResourceType::SHIELD_MODULE)],
        );
    }

    public function test_the_preview_changes_neither_the_gate_nor_the_stock_and_matches_the_tick(): void
    {
        $this->secondPlanet();
        $this->start(1);
        $this->grant($this->home, ResourceType::STEEL, 1500);

        $status = self::getContainer()->get(PlayerStatusService::class);
        $changes = [];
        for ($i = 0; $i < 2; ++$i) {
            foreach ($status->getStatus($this->player->getId())->planets as $planet) {
                foreach ($planet->storageLimits as $limit) {
                    if ($planet->id === (string) $this->home->getId() && $limit->resource === ResourceType::STEEL) {
                        $changes[] = $limit->changePerTick;
                    }
                }
            }
        }

        self::assertSame([-1000, -1000], $changes);
        $this->em->clear();
        $this->player = self::getContainer()->get(DemoSession::class)->findPlayer();
        $this->home = $this->player->getPlanets()->first();
        self::assertSame(1500, $this->home->getResourceAmount(ResourceType::STEEL));
        self::assertSame([0, 0, 1], [$this->gate()->getCompletedStages(), $this->gate()->getDelivered(ResourceType::STEEL), $this->gate()->getRunningStage()]);
    }

    // --- AC 3 ----------------------------------------------------------------

    public function test_a_paused_gate_takes_nothing_and_goes_on_after_resuming(): void
    {
        $this->secondPlanet();
        $this->start(1);
        $this->grant($this->home, ResourceType::STEEL, 400);
        $this->tick();

        $this->pause();
        $this->pause();
        $this->grant($this->home, ResourceType::STEEL, 250);
        $this->tick();
        $this->tick();

        self::assertSame(250, $this->home->getResourceAmount(ResourceType::STEEL));
        self::assertSame(400, $this->gate()->getDelivered(ResourceType::STEEL));
        self::assertTrue($this->gate()->isPaused());

        $this->pause(false);
        $this->tick();

        self::assertSame(0, $this->home->getResourceAmount(ResourceType::STEEL));
        self::assertSame(650, $this->gate()->getDelivered(ResourceType::STEEL));
        self::assertFalse($this->gate()->isPaused());
    }

    public function test_without_a_running_stage_there_is_nothing_to_pause(): void
    {
        foreach ([true, false] as $paused) {
            try {
                $this->pause($paused);
                self::fail('abgelehnt erwartet');
            } catch (StargateRefusedException $e) {
                self::assertSame(StargateRefusal::NOTHING_STARTED, $e->refusal);
                self::assertSame('Am Sternentor ist keine Stufe begonnen.', self::getContainer()->get(RefusalText::class)->for($e));
            }
        }
        self::assertNull($this->gate());
    }

    // --- AC 4 ----------------------------------------------------------------

    public function test_the_amounts_are_configured_in_one_place(): void
    {
        self::assertSame(
            [1 => ['steel' => 1000], 2 => ['hull_plate' => 200], 3 => ['shield_module' => 150], 4 => ['hull_plate' => 200, 'shield_module' => 150, 'titanium_bar' => 300]],
            array_column(array_map(static fn ($stage) => ['n' => $stage->number, 'cost' => $stage->cost], (new StargateStageConfig())->all()), 'cost', 'n'),
        );
    }

    private function shipWithSteel(int $amount): Ship
    {
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_LARGE, 0, cargoVolumeCapacity: 2000);
        $ship->setPlanet($this->home);
        $ship->loadResourceCargo(ResourceType::STEEL, $amount);
        $this->em->persist($ship);
        $this->em->flush();

        return $ship;
    }

    private function assertRefused(int $stage, StargateRefusal $refusal, string $text): void
    {
        try {
            $this->start($stage);
            self::fail("Stufe $stage hätte abgelehnt werden müssen");
        } catch (StargateRefusedException $e) {
            self::assertSame($refusal, $e->refusal);
            self::assertSame($text, self::getContainer()->get(RefusalText::class)->for($e));
        }
    }
}
