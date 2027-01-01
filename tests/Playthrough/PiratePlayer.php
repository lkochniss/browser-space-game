<?php

declare(strict_types=1);

namespace App\Tests\Playthrough;

use App\Battle\Command\AttackNestCommand;
use App\Battle\ValueObject\BattleStatus;
use App\Building\Command\DemolishBuildingCommand;
use App\Building\Service\BuildingCostConfig;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Crew\Command\StartCrewTrainingCommand;
use App\Crew\Repository\CrewRepository;
use App\Crew\ValueObject\CrewType;
use App\Fleet\Command\CreateFleetCommand;
use App\Planet\Model\Planet;
use App\POI\Model\DebrisField;
use App\POI\Model\PirateNest;
use App\POI\Repository\PoiRepository;
use App\POI\ValueObject\NestStrength;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Command\BuildShipCommand;
use App\Ship\Command\RepairShipCommand;
use App\Ship\Command\StartSalvageCommand;
use App\Ship\Command\UnloadCargoCommand;
use App\Ship\Model\Ship;
use App\Ship\Service\BuildShipCommandService;
use App\Ship\Service\RepairShipCommandService;
use App\Ship\Service\ShipBlueprintRegistry;
use App\Ship\Service\ShipCostConfig;
use App\Ship\ValueObject\ShipClass;
use App\Ship\ValueObject\ShipType;
use DomainException;

/**
 * Scenario A plus the weak pirate nest at home: captain, Frigate Mk I, attack whenever the nest stands and the hull is
 * full, salvage the debris, repair. The military steps go before settling, so they get the resources first.
 */
final class PiratePlayer extends HoppingPlayer
{
    /** Kept for repairs, above it the steel works is torn down so it stops eating iron bars. */
    private const STEEL_RESERVE = 150;

    private const ACADEMY_SILICON = 80;

    /** For probes and research once the silicon mine is gone. */
    private const SILICON_RESERVE = 400;

    /** @var array{battles: list<array{tick: int, won: bool, hull: int, rounds: int}>, repairs: int, lost: int, loot: array<string, int>, costs: array<string, int>, repairCosts: array<string, int>} */
    private array $military = ['battles' => [], 'repairs' => 0, 'lost' => 0, 'loot' => [], 'costs' => [], 'repairCosts' => []];

    private readonly bool $later;

    public function __construct(Game $game, Journal $journal, Scenario $scenario)
    {
        parent::__construct($game, $journal, Scenario::ALONE);
        $this->later = $scenario === Scenario::PIRATES_LATER;
    }

    /** @return array<string, mixed> */
    public function military(): array
    {
        return $this->military;
    }

    protected function obsolete(Planet $planet): array
    {
        // The military buildings need slots A never needs: once academy and probe lab stand, a silicon mine whose ore
        // lies there in plenty can go. Never the coal mine, the steel works lives on it.
        if ($this->later && !$this->journal->has('home3')) {
            return parent::obsolete($planet);
        }
        // The aluminium mine stays until the salvage ship is paid.
        $salvager = array_filter($this->game->ships(), static fn (Ship $ship): bool => $ship->getType() === ShipType::SALVAGE) !== [];
        $entries = array_filter(
            parent::obsolete($planet),
            static fn (array $entry): bool => $entry[0] !== BuildingType::SILICON_MINE && ($salvager || $entry[0] !== BuildingType::ALUMINUM_MINE),
        );
        $done = ($this->journal->has('captain') || $this->buildings($planet, BuildingType::ACADEMY) !== [])
            && ($this->unexplored() === [] || $this->buildings($planet, BuildingType::PROBE_LAB) !== []);

        return [
            ...array_values($entries),
            [BuildingType::SILICON_MINE, $done && $planet->getResourceAmount(ResourceType::SILICON) >= self::SILICON_RESERVE],
        ];
    }

    protected function sideGoals(Planet $home): iterable
    {
        $now = $this->game->now();
        if (!$home->hasShipyard($now) || ($this->later && !$this->journal->has('home3'))) {
            return;
        }
        $frigate = $salvager = null;
        foreach ($this->game->ships() as $ship) {
            if ($ship->getShipClass() === ShipClass::FRIGATE_MK1) {
                $frigate = $ship;
            } elseif ($ship->getType() === ShipType::SALVAGE) {
                $salvager = $ship;
            }
        }

        yield from $this->loot($home, $salvager);

        if ($frigate === null) {
            yield from $this->raiseFrigate($home);

            return;
        }
        if (!$frigate->isReady($now)) {
            return;
        }
        $this->journal->reach('frigate');
        yield from $this->dropSmelter($home);
        if ($salvager === null) {
            if ($home->getResourceAmount(ResourceType::ALUMINUM_ORE) < (new ShipCostConfig())->getResourceCost(ShipType::SALVAGE)[ResourceType::ALUMINUM_ORE->value]) {
                unset($this->retired[BuildingType::ALUMINUM_MINE->value]);
                yield $this->construct($home, BuildingType::ALUMINUM_MINE);
            }
            $result = $this->buildShip($home, ShipType::SALVAGE);
            // ACTED may also mean that only room for the price was made.
            yield $result === self::ACTED && str_ends_with($this->journal->lastEvent(), ShipType::SALVAGE->getLabel())
                ? $this->paid((new ShipCostConfig())->getResourceCost(ShipType::SALVAGE))
                : $result;
        }
        if ($frigate->isUnderRepair($now)) {
            return;
        }
        $hull = $frigate->getHullDamagedTo($now);
        if ($hull !== null && $hull < $this->game->service(ShipBlueprintRegistry::class)->hullOf($frigate)) {
            yield $this->repair($home, $frigate);

            return;
        }
        if ($frigate->getFleet() === null) {
            yield $this->hop($home, 'Flotte bilden', new CreateFleetCommand($this->game->playerId, [$frigate->getId()]));

            return;
        }
        foreach ($this->pois($home) as $poi) {
            if ($poi instanceof PirateNest && $poi->getStrength() === NestStrength::WEAK && $poi->isStanding($now)) {
                yield $this->attack($frigate, $poi);
            }
        }
    }

    /** @return iterable<string> */
    private function raiseFrigate(Planet $home): iterable
    {
        $crew = $this->game->service(CrewRepository::class);
        if ($crew->findIdleCaptain($home->getPlayer()) !== null) {
            $this->journal->reach('captain');
            // Trained, their slots are needed elsewhere. If he dies they are built again.
            foreach ([BuildingType::ACADEMY, BuildingType::OFFICER_QUARTERS] as $type) {
                $building = $this->buildings($home, $type)[0] ?? null;
                if ($building !== null && $building->isReady($this->game->now())) {
                    yield $this->dispatch($home, 'Abriss ' . $type->getLabel(), new DemolishBuildingCommand($home->getId(), $building->getId()));
                }
            }
        } elseif ($crew->countAliveByPlayerAndType($home->getPlayer(), CrewType::CAPTAIN) === 0) {
            // Q may have torn the silicon mine down before it turned to the military, like A does.
            if ($home->getResourceAmount(ResourceType::SILICON) < self::ACADEMY_SILICON) {
                unset($this->retired[BuildingType::SILICON_MINE->value]);
                yield $this->construct($home, BuildingType::SILICON_MINE);
            }
            yield $this->construct($home, BuildingType::ACADEMY);
            yield $this->construct($home, BuildingType::OFFICER_QUARTERS);
            if ($home->getPlayer()->hasAnyAcademy($this->game->now()) && $home->getPlayer()->getCrewCap($this->game->now()) > 0) {
                yield $this->dispatch($home, 'Captain ausbilden', new StartCrewTrainingCommand($this->game->playerId));
            }
        }
        yield $this->construct($home, BuildingType::STEEL_SMELTER);

        $bp = $this->game->service(ShipBlueprintRegistry::class)->get(ShipClass::FRIGATE_MK1);
        $step = 'Fregatte Mk I';
        foreach ($bp->buildCost as $resource => $amount) {
            $room = $this->makeRoom($home, ResourceType::from($resource), $amount, $bp->buildCost);
            if ($room !== null) {
                yield $room;
            }
        }
        if (!$this->isLeftOver($home, $bp->buildCost, $bp->populationCost)) {
            yield $this->blocked($home, $step, 'gespart für früheren Schritt', $bp->buildCost, $bp->populationCost);

            return;
        }
        $blocker = $this->game->service(BuildShipCommandService::class)->findBlocker($home, ShipClass::FRIGATE_MK1);
        if ($blocker !== null) {
            yield $this->resolve($home, $step, $blocker, $bp->buildCost, $bp->populationCost);

            return;
        }
        $result = $this->dispatch($home, $step, new BuildShipCommand($home->getId(), shipClass: ShipClass::FRIGATE_MK1), hop: true);
        yield $result === self::ACTED ? $this->paid($bp->buildCost) : $result;
    }

    private function construct(Planet $home, BuildingType $type): string
    {
        $level = ($this->buildings($home, $type)[0] ?? null)?->getLevel() ?? 0;
        $result = $this->build($home, $type);
        if ($result === self::ACTED && $level === 0 && str_contains($this->journal->lastEvent(), $type->getLabel() . ' 1')) {
            $this->paid((new BuildingCostConfig())->getCost($type, 0)->resources);
        }

        return $result;
    }

    /** @return iterable<string> */
    private function dropSmelter(Planet $home): iterable
    {
        $smelter = $this->buildings($home, BuildingType::STEEL_SMELTER)[0] ?? null;
        if ($smelter !== null && $smelter->isReady($this->game->now()) && $home->getResourceAmount(ResourceType::STEEL) >= self::STEEL_RESERVE) {
            yield $this->dispatch($home, 'Abriss Stahlwerk', new DemolishBuildingCommand($home->getId(), $smelter->getId()));
        }
    }

    private function repair(Planet $home, Ship $frigate): string
    {
        $service = $this->game->service(RepairShipCommandService::class);
        $cost = $service->getCost($frigate)->resources;
        $blocker = $service->findBlocker($frigate);
        if ($blocker !== null) {
            // Short of steel without a steel works: build it again.
            if (($cost[ResourceType::STEEL->value] ?? 0) > $home->getResourceAmount(ResourceType::STEEL)) {
                $result = $this->build($home, BuildingType::STEEL_SMELTER);
                if ($result === self::ACTED) {
                    return $result;
                }
            }

            return $this->resolve($home, 'Reparatur', $blocker, $cost, 0);
        }
        $result = $this->dispatch($home, 'Reparatur', new RepairShipCommand($frigate->getId()), hop: true);
        if ($result === self::ACTED) {
            ++$this->military['repairs'];
            $this->paid($cost, 'repairCosts');
        }

        return $result;
    }

    private function attack(Ship $frigate, PirateNest $nest): string
    {
        $ships = count($this->game->ships());
        try {
            $battle = $this->game->service(CommandBusInterface::class)->dispatch(new AttackNestCommand($this->game->playerId, $frigate->getFleet()->getId(), $nest->getId()));
        } catch (DomainException $e) {
            $this->journal->refused('Angriff', $e);

            return self::BLOCKED;
        }
        $won = $battle->getStatus() === BattleStatus::ENDED_ATTACKER_WIN;
        $rounds = $battle->getRounds();
        $this->game->em->clear();
        $lost = $ships - count($this->game->ships());
        $hull = 0;
        foreach ($this->game->ships() as $ship) {
            if ($ship->getShipClass() !== null) {
                $hull = $ship->getHullDamagedTo($this->game->now()) ?? $this->game->service(ShipBlueprintRegistry::class)->hullOf($ship);
            }
        }
        $this->military['lost'] += $lost;
        $this->military['battles'][] = ['tick' => $this->game->tick(), 'won' => $won, 'hull' => $hull, 'rounds' => $rounds];
        $this->journal->action(true);
        $this->journal->event(sprintf('home: Angriff %s, %d Runden, Hülle %d', $won ? 'gewonnen' : 'nicht gewonnen', $rounds, $hull));
        if ($won) {
            $this->journal->reach('battle');
        }

        return self::ACTED;
    }

    /** @return iterable<string> salvages the debris, steel first, and unloads it at home */
    private function loot(Planet $home, ?Ship $salvager): iterable
    {
        if ($salvager === null || !$salvager->isReady($this->game->now()) || $salvager->isSalvaging()) {
            return;
        }
        $cargo = $salvager->getCargo()->getResources();
        if ($cargo !== []) {
            $freight = [];
            foreach ($cargo as $resource => $amount) {
                $fits = $home->getUnloadableQuantity(ResourceType::from($resource), $amount, $this->game->now());
                if ($fits > 0) {
                    $freight[$resource] = $fits;
                }
            }
            if ($freight === []) {
                return;
            }
            $result = $this->hop($home, 'Beute entladen', new UnloadCargoCommand($salvager->getId(), $freight));
            if ($result === self::ACTED) {
                $this->paid($freight, 'loot');
            }
            yield $result;

            return;
        }
        foreach ($this->pois($home) as $poi) {
            foreach ($poi instanceof DebrisField ? [ResourceType::STEEL, ResourceType::IRON_BAR] : [] as $type) {
                if ($poi->getAmount($type) > 0) {
                    yield $this->hop($home, 'Bergung ' . $type->getLabel(), new StartSalvageCommand($salvager->getId(), $poi->getId(), $type));

                    return;
                }
            }
        }
    }

    /** @return iterable<\App\POI\Model\Poi> */
    private function pois(Planet $home): iterable
    {
        return $this->game->service(PoiRepository::class)->findBySolarSystem($home->getSolarSystem());
    }

    /**
     * @param array<string, int> $amounts
     * @param 'costs'|'repairCosts'|'loot' $to
     */
    private function paid(array $amounts, string $to = 'costs'): string
    {
        foreach ($amounts as $resource => $amount) {
            $this->military[$to][$resource] = ($this->military[$to][$resource] ?? 0) + $amount;
        }

        return self::ACTED;
    }
}
