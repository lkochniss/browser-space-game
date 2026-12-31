<?php

declare(strict_types=1);

namespace App\Tests\Stargate;

use App\Building\Service\BuildingCostConfig;
use App\Building\Service\BuildingUnlockConfig;
use App\Building\Service\ResourceBuildingMap;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Probe\Service\ProbeCostConfig;
use App\Probe\ValueObject\ProbeType;
use App\Research\Model\Prerequisite\BuildingLevelPrerequisite;
use App\Research\Model\Prerequisite\ResearchLevelPrerequisite;
use App\Research\Service\ResearchTree;
use App\Resource\Service\RefinementConfig;
use App\Resource\ValueObject\ResourceCategory;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Service\ShipCostConfig;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\Stargate\Service\StargateStageConfig;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\Query\Parameter;
use LogicException;

/**
 * T-279: Ab echtem Start sind alle Gebäude für die Güter der Stufen 1 bis 3 baubar. Gerechnet wird mit den Configs für Kosten,
 * Freischaltung, Forschung und Verarbeitung: ein Fixpunkt ab dem, was die Heimat hat. Fremde Vorkommen zählen erst, wenn
 * Überlichtflug, Sonde und Kolonieschiff erreichbar sind. Asteroidenfelder zählen nicht.
 */
final class StargateReachabilityTest extends IntegrationTestCase
{
    private const GALAXIES = 25;

    private const NEEDED = [
        BuildingType::STEEL_SMELTER,
        BuildingType::HULL_FOUNDRY,
        BuildingType::COMPOSITE_PLANT,
        BuildingType::PLASTIC_RESIN_MINE,
        BuildingType::SHIELD_ASSEMBLER,
        BuildingType::CHIP_FAB,
        BuildingType::TRITIUM_MINE,
    ];

    public function test_every_good_of_the_three_stages_can_be_made_in_every_galaxy(): void
    {
        for ($i = 0; $i < self::GALAXIES; ++$i) {
            [$home, $foreign] = $this->galaxy();
            [$goods, $buildings] = $this->closure($home, $foreign);

            foreach ((new StargateStageConfig())->all() as $stage) {
                foreach (array_keys($stage->cost) as $good) {
                    self::assertArrayHasKey($good, $goods, "Galaxie $i, Stufe {$stage->number}: $good nicht herstellbar");
                }
            }
            foreach (self::NEEDED as $type) {
                self::assertArrayHasKey($type->value, $buildings, "Galaxie $i: {$type->value} nicht baubar");
            }
            $this->em->clear();
        }
    }

    /** Gegenprobe: ohne die Welten aus T-369 scheitern die Stufen 2 und 3, die Rechnung sieht also das fehlende Vorkommen. */
    public function test_without_the_guaranteed_worlds_stages_two_and_three_are_out_of_reach(): void
    {
        [$home, $foreign] = $this->galaxy();
        $without = static fn (PlanetType ...$types): array => array_values(array_filter($foreign, static fn (Planet $p): bool => !in_array($p->getType(), $types, true)));

        [$noOcean] = $this->closure($home, $without(PlanetType::OCEAN));
        [$noTritium] = $this->closure($home, $without(PlanetType::ICE, PlanetType::VOLCANIC));
        [$homeOnly] = $this->closure($home, []);

        self::assertArrayHasKey('steel', $homeOnly, 'Stufe 1 geht allein mit der Heimat');
        self::assertArrayNotHasKey('hull_plate', $noOcean);
        self::assertArrayNotHasKey('shield_module', $noTritium);
    }

    /** @return array{Planet, list<Planet>} */
    private function galaxy(): array
    {
        $playerId = PlayerId::generate();
        self::getContainer()->get(CommandBusInterface::class)->dispatch(new ClaimStartPlanetCommand($playerId, PlanetId::generate()));
        $home = $this->em->find(Player::class, $playerId)->getPlanets()->first();
        $systems = $this->em->createQuery('SELECT s FROM ' . SolarSystem::class . ' s WHERE s.positionX >= :x AND s != :home')
            ->setParameters(new ArrayCollection([
                new Parameter('x', $home->getSolarSystem()->getPositionX()),
                new Parameter('home', $home->getSolarSystem()->getId()),
            ]))->getResult();
        self::assertCount(4, $systems);

        return [$home, array_map(static fn (SolarSystem $s): Planet => $s->getPlanets()->first(), $systems)];
    }

    /**
     * @param list<Planet> $foreign
     *
     * @return array{array<string, true>, array<string, true>} erreichbare Rohstoffe und Gebäude
     */
    private function closure(Planet $home, array $foreign): array
    {
        $costs = new BuildingCostConfig();
        $unlocks = new BuildingUnlockConfig();
        $tree = new ResearchTree();
        $recipes = new RefinementConfig();
        $map = new ResourceBuildingMap();
        $ships = new ShipCostConfig();
        $probes = new ProbeCostConfig();

        $goods = $buildings = $research = [];
        foreach ($home->getResources() as $stock) {
            $goods[$stock->getType()->value] = true;
        }
        foreach ($home->getBuildings() as $building) {
            $buildings[$building->getType()->value] = true;
        }
        $affordable = static function (array $cost) use (&$goods): bool {
            return array_diff_key($cost, $goods) === [];
        };

        do {
            $size = count($goods) + count($buildings) + count($research);
            $colonies = isset($research['ftl_hyperdrive'], $buildings[BuildingType::SHIPYARD->value], $buildings[BuildingType::PROBE_LAB->value])
                && $affordable($ships->getResourceCost(ShipType::COLONY_SHIP))
                && $affordable($probes->getResourceCost(ProbeType::SYSTEM));
            $planets = $colonies ? [$home, ...$foreign] : [$home];

            foreach (BuildingType::cases() as $type) {
                try {
                    $cost = $costs->getCost($type)->resources;
                } catch (LogicException) {
                    continue;
                }
                $unlock = $unlocks->requiredResearch($type);
                if (($unlock === null || isset($research[$unlock['slug']])) && $affordable($cost)) {
                    $buildings[$type->value] = true;
                }
            }
            // Vorkommen mit Mine darauf.
            foreach ($planets as $planet) {
                foreach ($planet->getResourceDeposits() as $deposit) {
                    foreach ($map->getBuildingsForResource($deposit->getResourceType()) as $mine) {
                        if (isset($buildings[$mine])) {
                            $goods[$deposit->getResourceType()->value] = true;
                        }
                    }
                }
            }
            foreach ($recipes->getAllRecipes() as $recipe) {
                if (isset($buildings[$recipe->building->value]) && $affordable($recipe->inputs)) {
                    $goods[$recipe->output->value] = true;
                }
            }
            foreach ($tree->all() as $node) {
                if (!isset($buildings[BuildingType::RESEARCH_LAB->value]) || !$affordable($node->resourceCostBase)) {
                    continue;
                }
                if ($node->requiredLabLevel > 1 && !$affordable($costs->getCost(BuildingType::RESEARCH_LAB, 1)->resources)) {
                    continue;
                }
                foreach ($node->prerequisites as $prerequisite) {
                    $met = match (true) {
                        $prerequisite instanceof ResearchLevelPrerequisite => isset($research[$prerequisite->slug]),
                        $prerequisite instanceof BuildingLevelPrerequisite => isset($buildings[$prerequisite->buildingType->value])
                            && ($prerequisite->level === 1 || $affordable($costs->getCost($prerequisite->buildingType, 1)->resources)),
                        default => throw new LogicException('unbekannte Voraussetzung ' . $prerequisite::class),
                    };
                    if (!$met) {
                        continue 2;
                    }
                }
                $research[$node->slug] = true;
            }
        } while ($size !== count($goods) + count($buildings) + count($research));

        return [$goods, $buildings];
    }
}
