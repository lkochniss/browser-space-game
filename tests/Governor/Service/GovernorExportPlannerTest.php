<?php

declare(strict_types=1);

namespace App\Tests\Governor\Service;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Governor\Command\SetGovernorTaskCommand;
use App\Governor\Model\GovernorPost;
use App\Governor\Service\GovernorExportPlanner;
use App\Governor\ValueObject\GovernorExport;
use App\Governor\ValueObject\GovernorPlan;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Research\Model\PlayerResearch;
use App\Resource\Service\MiningResearch;
use App\Resource\Service\RefinementConfig;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Governor\GovernedColonies;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;

/** T-349 (aus der QA von T-348): Wem ein Gouverneur seinen Überschuss schickt, je Art von Mangel. */
final class GovernorExportPlannerTest extends IntegrationTestCase
{
    use GovernedColonies;

    private Player $player;
    private GovernorPost $post;

    protected function setUp(): void
    {
        parent::setUp();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->player = self::getContainer()->get(DemoSession::class)->reset();
        // Die Heimat braucht nichts davon, außer ein Test will es so.
        foreach (['iron_ore', 'water', 'food', 'oxygen'] as $supply) {
            $this->home()->ensureResource(ResourceType::from($supply))->setAmount(2000);
        }
        $source = $this->colony($this->player, PlanetType::VOLCANIC, people: 60, stock: ['iron_ore' => 640, 'water' => 2000, 'food' => 2000, 'oxygen' => 3000]);
        foreach ([BuildingType::HUB, BuildingType::IRON_MINE] as $type) {
            $this->built($source, $type);
        }
        $source->setBulkShares(['iron_ore' => 16, 'coal' => 84]);
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 0, cargoVolumeCapacity: 200);
        $ship->setPlanet($source);
        $this->em->persist($ship);
        $this->post = $this->govern($source);
    }

    public function test_the_input_of_a_refinery_on_a_planet_without_a_governor(): void
    {
        $colony = $this->refinery();
        $perDay = $this->inputPerDay();

        $colony->ensureResource(ResourceType::IRON_ORE)->setAmount($perDay);
        self::assertNull($this->export(), 'reicht einen Tag');

        $colony->ensureResource(ResourceType::IRON_ORE)->setAmount($perDay - 1);
        $this->assertGoesTo($colony);
    }

    /** Mit Forschung verarbeitet die Eisenhütte mehr, dann reicht derselbe Bestand keinen Tag. */
    public function test_research_and_an_industry_world_raise_what_a_refinery_needs(): void
    {
        $colony = $this->refinery();
        $perDay = $this->inputPerDay();
        $colony->ensureResource(ResourceType::IRON_ORE)->setAmount($perDay);
        self::assertNull($this->export());

        $this->em->persist(PlayerResearch::generate($this->player, MiningResearch::NODE, 3));
        $this->em->flush();
        $this->assertGoesTo($colony);

        $this->em->createQuery('DELETE FROM ' . PlayerResearch::class)->execute();
        self::assertNull($this->export());
        $this->built($colony, BuildingType::INDUSTRIAL_COMPLEX);
        self::assertGreaterThan(1.0, $colony->getIndustryMultiplier($this->now()));
        $this->assertGoesTo($colony);
    }

    public function test_the_home_planet_counts_like_any_other_without_a_governor(): void
    {
        $home = $this->home();
        $this->built($home, BuildingType::IRON_SMELTER);
        self::assertNull($this->export());

        $home->getResource(ResourceType::IRON_ORE)->setAmount(0);
        $this->assertGoesTo($home);
    }

    /** Einen knappen Versorger ohne Gouverneur behebt sonst niemand. */
    public function test_supplies_of_a_planet_without_a_governor(): void
    {
        $source = $this->post->getPlanet();
        $source->getPopulation()->grow(140);
        $this->built($source, BuildingType::WATER_RECLAIMER, 8);
        // Sonst passt der eigene Vorrat für einen Tag nicht ins Lager und nichts ist übrig.
        $tank = Building::createNewBuilding(BuildingType::DEPOT, StorageKind::WATER_TANK);
        $tank->setLevel(5);
        $source->addBuilding($tank);
        $water = $source->getStorageLimitQuantity(ResourceType::WATER, $this->now());
        $source->ensureResource(ResourceType::WATER)->setAmount($water);
        $colony = $this->colony($this->player, PlanetType::TERRAN, stock: ['water' => 10, 'food' => 2000]);

        $export = $this->export();

        self::assertInstanceOf(GovernorExport::class, $export);
        self::assertSame($colony, $export->target);
        self::assertSame(ResourceType::WATER, $export->goods[0]->resource);
    }

    /** T-392: Ein Transporter in der Werft steht nicht zur Wahl, sonst stünde der Posten bis zum Ende der Reparatur. */
    public function test_a_transporter_under_repair_is_not_free(): void
    {
        $source = $this->post->getPlanet();
        $planner = self::getContainer()->get(GovernorExportPlanner::class);
        [$ship] = $planner->freeTransporters($source, $this->now());

        $ship->startRepair($this->now()->modify('+1 hour'));

        self::assertSame([], $planner->freeTransporters($source, $this->now()));
        self::assertSame([$ship], $planner->freeTransporters($source, $this->now()->modify('+1 hour')));
    }

    /** T-349: Was er täglich liefern soll, verschenkt er nicht nebenher. */
    public function test_the_good_of_his_task_is_no_surplus(): void
    {
        $colony = $this->refinery();
        $colony->ensureResource(ResourceType::IRON_ORE)->setAmount(0);
        $this->assertGoesTo($colony);
        self::getContainer()->get(CommandBusInterface::class)->dispatch(
            new SetGovernorTaskCommand($this->player->getId(), $this->post->getGovernor()->getId(), $this->home()->getId(), ResourceType::IRON_ORE, 100),
        );

        self::assertNull($this->export());
    }

    private function refinery(): Planet
    {
        $colony = $this->colony($this->player, PlanetType::TERRAN, people: 200, stock: ['water' => 2000, 'food' => 2000]);
        $this->built($colony, BuildingType::HUB, 3);
        $this->built($colony, BuildingType::IRON_SMELTER);
        // Im kleinsten Lager läge die Zielmenge unter dem Bedarf eines Tages.
        $this->built($colony, BuildingType::DEPOT, 5);

        return $colony;
    }

    /** Erz für eine Eisenhütte Stufe 1 an einem Spieltag, ohne Forschung. */
    private function inputPerDay(): int
    {
        $recipe = self::getContainer()->get(RefinementConfig::class)->getRecipeForBuilding(BuildingType::IRON_SMELTER);

        return 96 * $recipe->outputAmount * $recipe->inputs[ResourceType::IRON_ORE->value];
    }

    private function assertGoesTo(Planet $target): void
    {
        $export = $this->export();
        self::assertInstanceOf(GovernorExport::class, $export);
        self::assertSame($target, $export->target);
        self::assertSame(ResourceType::IRON_ORE, $export->goods[0]->resource);
    }

    private function export(): mixed
    {
        // Nur der Mangel der anderen zählt hier, nicht worauf er selbst spart.
        $plans = [(string) $this->post->getPlanet()->getId() => new GovernorPlan()];

        return self::getContainer()->get(GovernorExportPlanner::class)->find($this->post, $plans, $this->now());
    }

    private function home(): Planet
    {
        return $this->player->getPlanets()->first();
    }

    private function now(): DateTimeImmutable
    {
        return self::getContainer()->get(AdjustableClock::class)->now();
    }
}
