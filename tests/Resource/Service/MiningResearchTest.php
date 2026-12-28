<?php

declare(strict_types=1);

namespace App\Tests\Resource\Service;

use App\Building\Model\Building;
use App\Building\Service\ResourceBuildingMap;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Player\Repository\PlayerRepository;
use App\Player\ValueObject\PlayerId;
use App\Research\Command\StartResearchCommand;
use App\Research\Exception\PrerequisiteNotMetException;
use App\Research\Model\PlayerResearch;
use App\Research\Repository\ActiveResearchRepository;
use App\Research\Repository\PlayerResearchRepository;
use App\Research\Service\ResearchDurationConfig;
use App\Research\Service\ResearchTree;
use App\Resource\Model\ResourceDeposit;
use App\Resource\Service\MiningResearch;
use App\Resource\Service\RefinementConfig;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Planet\BulkShares;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Processor\RefinementProductionProcessor;
use App\Tick\Processor\ResourceProductionProcessor;
use App\Tick\Service\TimeAdvanceService;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-301, T-302: Fördertechnik, Forschung ohne Stufengrenze für alle Minen, Schmelzen und Raffinerien.
 */
final class MiningResearchTest extends IntegrationTestCase
{
    public function test_the_bonus_jumps_early_then_flattens_and_never_reaches_the_limit(): void
    {
        foreach ([0 => 1.0, 1 => 1.4, 2 => 1 + 4 / 6, 4 => 2.0, 16 => 2.6, 36 => 2.8] as $level => $expected) {
            self::assertEqualsWithDelta($expected, MiningResearch::multiplier($level), 1e-9, "Stufe $level");
        }
        foreach ([1000, 1_000_000, PHP_INT_MAX] as $level) {
            self::assertLessThan(3.0, MiningResearch::multiplier($level), "Stufe $level");
        }
    }

    public function test_cost_and_duration_grow_by_factor_one_point_six_without_a_level_limit(): void
    {
        $node = (new ResearchTree())->get(MiningResearch::NODE);
        $config = new ResearchDurationConfig();

        self::assertTrue($node->allowsLevel(1_000_000));
        self::assertSame(
            [['iron_ore' => 100, 'coal' => 50], ['iron_ore' => 160, 'coal' => 80], ['iron_ore' => 256, 'coal' => 128]],
            array_map(static fn (int $level): array => $config->resourceCost($node, $level), [1, 2, 3]),
        );
        self::assertSame([600, 960, 1536], array_map(
            static fn (int $level): int => $config->durationSeconds($node, $level, 1.0),
            [1, 2, 3],
        ));
    }

    /** @return iterable<string, array{ResourceType}> */
    public static function ores(): iterable
    {
        foreach ([
            ResourceType::IRON_ORE, ResourceType::COAL, ResourceType::COPPER_ORE, ResourceType::SILICON, ResourceType::ALUMINUM_ORE,
            ResourceType::TITANIUM_ORE, ResourceType::URANIUM_ORE, ResourceType::PLASTIC_RESIN, ResourceType::TRITIUM_ORE,
        ] as $type) {
            yield $type->value => [$type];
        }
    }

    /** Mine Stufe 5, damit nichts abgerundet wird. */
    #[DataProvider('ores')]
    public function test_every_mine_digs_forty_percent_more_with_level_one(ResourceType $ore): void
    {
        $planet = $this->minePlanet($this->player(), $ore);
        BulkShares::set($planet, [$ore->value => 100]);
        $before = $this->dig($planet, $ore);
        $this->research($planet->getPlayer(), 1);

        self::assertSame((int) round($before * 1.4), $this->dig($planet, $ore));
        self::assertGreaterThan(0, $before);
    }

    /** Stufe 6 sind genau ×2,2: der Gleitkommafehler darf keine Einheit kosten. */
    public function test_even_amounts_are_not_cut_by_rounding(): void
    {
        $planet = $this->minePlanet($this->player(), ResourceType::IRON_ORE, 1);
        $level = 0;
        foreach ([1 => 21, 4 => 30, 6 => 33, 16 => 39, 36 => 42] as $next => $expected) {
            $this->research($planet->getPlayer(), $next, $level);
            $level = $next;
            self::assertSame($expected, $this->dig($planet, ResourceType::IRON_ORE), "Stufe $next");
        }
    }

    public function test_the_research_counts_only_for_its_player_and_needs_a_deposit(): void
    {
        $mine = $this->minePlanet($this->player(), ResourceType::IRON_ORE);
        $other = $this->minePlanet($this->player(), ResourceType::IRON_ORE);
        $empty = $this->minePlanet($mine->getPlayer(), ResourceType::IRON_ORE, 5, 0);
        $this->research($mine->getPlayer(), 4);

        self::assertSame(150, $this->dig($mine, ResourceType::IRON_ORE));
        self::assertSame(75, $this->dig($other, ResourceType::IRON_ORE));
        self::assertSame(0, $this->dig($empty, ResourceType::IRON_ORE));
    }

    /** Lager und Vorkommen bleiben die Grenze: die schnellere Mine pausiert, es geht nichts verloren. */
    public function test_a_faster_mine_still_pauses_at_the_storage_limit_and_the_deposit(): void
    {
        $planet = $this->minePlanet($this->player(), ResourceType::IRON_ORE);
        $this->research($planet->getPlayer(), 4);
        $limit = $planet->maxAddableQuantity(ResourceType::IRON_ORE, 1_000_000);
        BulkShares::set($planet, [ResourceType::IRON_ORE->value => 100]);
        $planet->ensureResource(ResourceType::IRON_ORE)->setAmount($limit - 30);
        $deposit = $planet->getResourceDeposit(ResourceType::IRON_ORE)->getAmount();

        self::assertSame(30, $this->dig($planet, ResourceType::IRON_ORE));
        self::assertSame(0, $this->dig($planet, ResourceType::IRON_ORE));
        self::assertSame($deposit - 30, $planet->getResourceDeposit(ResourceType::IRON_ORE)->getAmount());

        $rest = $this->minePlanet($planet->getPlayer(), ResourceType::IRON_ORE, 5, 70);
        self::assertSame(70, $this->dig($rest, ResourceType::IRON_ORE));
        self::assertSame(0, $rest->getResourceDeposit(ResourceType::IRON_ORE)->getAmount());
    }

    /** Die Bremse bei riesigen Beständen halbiert auch den Bonus: 75 × 2 × 0,5. */
    public function test_the_stockpile_soft_cap_still_applies(): void
    {
        $planet = $this->minePlanet($this->player(), ResourceType::IRON_ORE);
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::DEPOT, 5000));
        BulkShares::set($planet, [ResourceType::IRON_ORE->value => 100]);
        $planet->ensureResource(ResourceType::IRON_ORE)->setAmount(700_000);
        $this->research($planet->getPlayer(), 4);

        self::assertSame(75, $this->dig($planet, ResourceType::IRON_ORE));
    }

    /**
     * Vom echten Start aus: nach den Grundlagen erforschbar, Stufe 1 bis 4 passen in die anfänglichen Lagergrenzen
     * der Heimat, und der Tick nach der Fertigstellung fördert schon mehr.
     */
    public function test_a_new_player_can_research_it_after_basic_mining_and_benefits_in_the_next_tick(): void
    {
        $playerId = PlayerId::generate();
        $bus = self::getContainer()->get(CommandBusInterface::class);
        $bus->dispatch(new ClaimStartPlanetCommand($playerId, PlanetId::generate()));
        $player = self::getContainer()->get(PlayerRepository::class)->find($playerId);
        $home = $player->getPlanets()->first();
        $home->addBuilding(new Building(BuildingId::generate(), BuildingType::RESEARCH_LAB, 1));
        $config = new ResearchDurationConfig();
        $node = (new ResearchTree())->get(MiningResearch::NODE);
        foreach ($config->resourceCost($node, 4) as $ore => $amount) {
            $type = ResourceType::from($ore);
            $home->ensureResource($type)->setAmount(0);
            self::assertGreaterThanOrEqual($amount, $home->maxProducibleQuantity($type, 10_000), $ore);
            $home->ensureResource($type)->setAmount(100);
        }
        $this->em->flush();

        try {
            $bus->dispatch(new StartResearchCommand($player->getId(), MiningResearch::NODE));
            self::fail('Grundlagen-Bergbau fehlt');
        } catch (PrerequisiteNotMetException) {
        }
        self::assertSame(100, $home->getResourceAmount(ResourceType::COAL));
        self::assertNull(self::getContainer()->get(ActiveResearchRepository::class)->findActiveForPlayer($player));

        $this->em->persist(PlayerResearch::generate($player, 'basic_mining', 1));
        $this->em->flush();
        $bus->dispatch(new StartResearchCommand($player->getId(), MiningResearch::NODE));
        self::assertSame([0, 50], [$home->getResourceAmount(ResourceType::IRON_ORE), $home->getResourceAmount(ResourceType::COAL)]);

        $time = self::getContainer()->get(TimeAdvanceService::class);
        $homeId = $home->getId();
        $time->advance($playerId, 900);
        $home = $this->em->find(Planet::class, $homeId);
        self::assertSame(1, self::getContainer()->get(PlayerResearchRepository::class)
            ->findOneByPlayerAndSlug($home->getPlayer(), MiningResearch::NODE)?->getLevel());
        self::assertSame(105, $home->getResourceAmount(ResourceType::IRON_ORE));
    }

    /** @return iterable<string, array{BuildingType}> */
    public static function refineries(): iterable
    {
        foreach (BuildingType::cases() as $type) {
            if ((new RefinementConfig())->getRecipeForBuilding($type) !== null) {
                yield $type->value => [$type];
            }
        }
    }

    /** T-302: auch Anlagen mit 1 Einheit je Tick. Über 5 Ticks ist es immer genau 40 % mehr, egal wann man zählt. */
    #[DataProvider('refineries')]
    public function test_every_refinery_processes_forty_percent_more_with_level_one(BuildingType $type): void
    {
        $recipe = (new RefinementConfig())->getRecipeForBuilding($type);
        $planet = $this->refineryPlanet($type, 300);
        $before = $this->refine($planet, $type, 5);
        self::assertSame(5 * $recipe->outputAmount, $before);
        $this->research($planet->getPlayer(), 1);

        foreach ([0, 1, 2, 3, 4] as $offset) {
            $stock = array_map(static fn (string $input): int => $planet->getResourceAmount(ResourceType::from($input)), array_keys($recipe->inputs));
            $output = $this->refine($planet, $type, 5, $offset);
            self::assertSame((int) round($before * 1.4), $output, "ab Tick $offset");
            // Der Einsatz wächst genau im Rezeptverhältnis.
            foreach (array_keys($recipe->inputs) as $i => $input) {
                self::assertSame(
                    $output * $recipe->inputs[$input],
                    $stock[$i] - $planet->getResourceAmount(ResourceType::from($input)),
                    $input,
                );
            }
        }
    }

    public function test_a_faster_smelter_never_makes_more_than_the_ore_allows(): void
    {
        $planet = $this->refineryPlanet(BuildingType::IRON_SMELTER, 0);
        $this->research($planet->getPlayer(), 36);
        $planet->ensureResource(ResourceType::IRON_ORE)->setAmount(9);
        $planet->ensureResource(ResourceType::COAL)->setAmount(100);

        // 9 Erz reichen für 4 Barren, eins bleibt liegen.
        self::assertSame(4, $this->refine($planet, BuildingType::IRON_SMELTER, 1));
        self::assertSame([1, 96], [$planet->getResourceAmount(ResourceType::IRON_ORE), $planet->getResourceAmount(ResourceType::COAL)]);
        self::assertSame(0, $this->refine($planet, BuildingType::IRON_SMELTER, 5, 1));
        self::assertSame([1, 96], [$planet->getResourceAmount(ResourceType::IRON_ORE), $planet->getResourceAmount(ResourceType::COAL)]);
    }

    private function refineryPlanet(BuildingType $type, int $inputs): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate(), PlanetType::TERRAN, PlanetSize::MEDIUM);
        $this->player()->claimPlanet($planet);
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::HUB, 1000));
        $planet->getPopulation()->grow(100_000); // T-271: genug Arbeiter
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::DEPOT, 1000));
        $planet->addBuilding(new Building(BuildingId::generate(), $type, 1));
        $recipe = (new RefinementConfig())->getRecipeForBuilding($type);
        $planet->setStorageLimitPercent($recipe->output, 100);
        foreach (array_keys($recipe->inputs) as $input) {
            $planet->ensureResource(ResourceType::from($input))->setAmount($inputs);
        }
        $this->em->persist($planet);
        $this->em->flush();

        return $planet;
    }

    /** @return int Zuwachs am Produkt über so viele Ticks */
    private function refine(Planet $planet, BuildingType $type, int $ticks, int $offset = 0): int
    {
        $output = (new RefinementConfig())->getRecipeForBuilding($type)->output;
        $before = $planet->getResourceAmount($output);
        $processor = self::getContainer()->get(RefinementProductionProcessor::class);
        for ($tick = 0; $tick < $ticks; ++$tick) {
            $processor->process($planet, new \DateTimeImmutable('@' . (1_893_456_000 + ($offset + $tick) * 900)));
        }

        return $planet->getResourceAmount($output) - $before;
    }

    private function player(): Player
    {
        $player = new Player(PlayerId::generate());
        $this->em->persist($player);
        $this->em->flush();

        return $player;
    }

    private function research(Player $player, int $level, int $from = 0): void
    {
        $known = self::getContainer()->get(PlayerResearchRepository::class)->findOneByPlayerAndSlug($player, MiningResearch::NODE);
        if ($known === null) {
            $this->em->persist(PlayerResearch::generate($player, MiningResearch::NODE, $level));
        }
        for ($i = $from; $known !== null && $i < $level; ++$i) {
            $known->incrementLevel();
        }
        $this->em->flush();
    }

    private function minePlanet(Player $player, ResourceType $ore, int $level = 5, int $deposit = 100_000): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate(), PlanetType::TERRAN, PlanetSize::MEDIUM);
        $player->claimPlanet($planet);
        $mine = array_values(array_filter(
            BuildingType::cases(),
            static fn (BuildingType $type): bool => (new ResourceBuildingMap())->canProduce($type, $ore),
        ))[0];
        $planet->addBuilding(new Building(BuildingId::generate(), BuildingType::HUB, 1000));
        $planet->getPopulation()->grow(100_000); // T-271: genug Arbeiter
        $planet->addBuilding(new Building(BuildingId::generate(), $mine, $level));
        $planet->addDeposit(ResourceDeposit::generateDepositWithAmount($ore, $deposit));
        $this->em->persist($planet);
        $this->em->flush();

        return $planet;
    }

    private function dig(Planet $planet, ResourceType $ore): int
    {
        $before = $planet->getResourceAmount($ore);
        self::getContainer()->get(ResourceProductionProcessor::class)->process($planet);

        return $planet->getResourceAmount($ore) - $before;
    }
}
