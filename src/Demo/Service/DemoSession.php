<?php

declare(strict_types=1);

namespace App\Demo\Service;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\ClockInterface;
use App\Common\Interface\CommandBusInterface;
use App\Common\Model\WorldClock;
use App\Demo\Exception\OutdatedSaveException;
use App\Faction\Service\FactionSeedService;
use App\Planet\Command\ClaimStartPlanetCommand;
use App\Planet\ValueObject\PlanetId;
use App\Player\Exception\PlayerNotFoundException;
use App\Player\Model\Player;
use App\Player\Repository\PlayerRepository;
use App\Player\ValueObject\PlayerId;
use App\POI\Model\AsteroidField;
use App\POI\Model\DebrisField;
use App\POI\Model\Wormhole;
use App\POI\Repository\PoiRepository;
use App\POI\ValueObject\PoiId;
use App\Resource\ValueObject\ResourceType;
use App\SolarSystem\Repository\SolarSystemRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use LogicException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * T-198: Demo-Einstieg für Konsole und Web. Nur hier steht, welcher Spieler
 * gespielt wird; alle anderen Services bekommen die Spieler-ID.
 */
readonly class DemoSession
{
    public function __construct(
        private EntityManagerInterface $em,
        private PlayerRepository $playerRepository,
        private SolarSystemRepository $solarSystemRepository,
        private PoiRepository $poiRepository,
        private FactionSeedService $factionSeed,
        private CommandBusInterface $bus,
        private ClockInterface $clock,
        #[Autowire('%kernel.environment%')]
        private string $kernelEnv,
    ) {
    }

    /**
     * T-250: Legt den Spieler an, wenn es nachweislich keinen gibt. Verworfen wird
     * dabei nie etwas: ohne Tabellen wird aufgebaut, mit Tabellen nur befüllt.
     */
    public function getOrCreatePlayer(): Player
    {
        $player = $this->findPlayer();
        if ($player !== null) {
            return $player;
        }

        // Nie über reset(): legt gleichzeitig ein anderer Prozess das Schema an, scheitert
        // createSchema(), statt den neuen Spielstand zu verwerfen.
        if (!$this->schemaExists()) {
            $this->assertMayChangeSchema();
            (new SchemaTool($this->em))->createSchema($this->em->getMetadataFactory()->getAllMetadata());
        }

        return $this->populate();
    }

    /**
     * Der Demo-Spieler, oder NULL ohne Tabellen bzw. ohne Spieler.
     * Lesefehler werden durchgereicht.
     *
     * @throws OutdatedSaveException
     */
    public function findPlayer(): ?Player
    {
        if (!$this->schemaExists()) {
            return null;
        }
        $this->assertSchemaIsCurrent();
        $this->addMissingWorldClock();

        return $this->playerRepository->findAll()[0] ?? null;
    }

    /**
     * FALSE nur, wenn die Datenbank nachweislich keine Tabelle hat.
     */
    public function schemaExists(): bool
    {
        return $this->em->getConnection()->createSchemaManager()->listTableNames() !== [];
    }

    /**
     * T-169: Verwirft den ganzen Spielstand (Schema-Drop, auch den Uhr-Offset)
     * und legt Spieler, Galaxie und Startguthaben neu an.
     */
    public function reset(): Player
    {
        // reset() löscht alle Tabellen: nie auf einer dev- oder prod-Datenbank.
        $this->assertMayChangeSchema();

        $tool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        if ($this->schemaExists()) {
            $tool->dropSchema($metadata);
        }
        $tool->createSchema($metadata);

        return $this->populate();
    }

    private function populate(): Player
    {
        $this->assertMayChangeSchema();
        $this->factionSeed->seed();

        $playerId = PlayerId::generate();
        $this->bus->dispatch(new ClaimStartPlanetCommand($playerId, PlanetId::generate()));

        $player = $this->playerRepository->find($playerId)
            ?? throw new PlayerNotFoundException($playerId);
        $this->applyDemoBuff($player);
        $this->ensureDemoGalaxyContent();

        return $player;
    }

    private function assertMayChangeSchema(): void
    {
        if (!$this->mayChangeSchema()) {
            throw new LogicException(sprintf('Demo session must not run in env "%s".', $this->kernelEnv));
        }
    }

    private function mayChangeSchema(): bool
    {
        return in_array($this->kernelEnv, ['demo', 'test'], true);
    }

    /**
     * T-199: Spielstände von vorher haben keine Tabelle für die Weltuhr. Nachrüsten
     * statt zurücksetzen, der Offset beginnt bei 0.
     */
    private function addMissingWorldClock(): void
    {
        if (!$this->mayChangeSchema()) {
            return;
        }

        $metadata = $this->em->getClassMetadata(WorldClock::class);
        if ($this->em->getConnection()->createSchemaManager()->tablesExist([$metadata->getTableName()])) {
            return;
        }
        (new SchemaTool($this->em))->createSchema([$metadata]);
    }

    /**
     * T-250: Jede gemappte Tabelle und Spalte muss da sein. Die Weltuhr-Tabelle
     * darf fehlen, sie wird nachgerüstet.
     *
     * @throws OutdatedSaveException
     */
    private function assertSchemaIsCurrent(): void
    {
        $schemaManager = $this->em->getConnection()->createSchemaManager();
        $existing = array_map(strtolower(...), $schemaManager->listTableNames());
        $expected = (new SchemaTool($this->em))
            ->getSchemaFromMetadata($this->em->getMetadataFactory()->getAllMetadata());
        $optional = $this->em->getClassMetadata(WorldClock::class)->getTableName();

        $missing = [];
        foreach ($expected->getTables() as $table) {
            $name = $table->getName();
            if (!in_array(strtolower($name), $existing, true)) {
                if ($name !== $optional) {
                    $missing[] = $name;
                }
                continue;
            }

            $columns = [];
            foreach ($schemaManager->listTableColumns($name) as $column) {
                $columns[] = strtolower($column->getName());
            }
            foreach ($table->getColumns() as $column) {
                if (!in_array(strtolower($column->getName()), $columns, true)) {
                    $missing[] = $name . '.' . $column->getName();
                }
            }
        }

        if ($missing !== []) {
            throw new OutdatedSaveException($missing);
        }
    }

    /**
     * T-082b/T-082e: Start-Planet bekommt Hub L1 + großzügigen Resource-Buff.
     *
     * Day-1 soll flüssig spielbar sein: Tier-0-Bauten + erste Forschung möglich
     * ohne Mining-Tick abzuwarten + ohne Wasser/Nahrung-Sorge. Long-term-Survival
     * via T-097a Renewable-Producer.
     */
    private function applyDemoBuff(Player $player): void
    {
        $startPlanet = $player->getPlanets()->first();
        if ($startPlanet === false) {
            return;
        }

        $now = $this->clock->now();
        // T-172: HQ wird via ClaimStartPlanet auto-built. Demo-Buff legt zusätzlich
        // 1 HUB L1 als Wohnsiedlung an → Pop-Cap-Boost für Day-1.
        $hub = new Building(BuildingId::generate(), BuildingType::HUB, 1);
        $hub->setFinishedAt($now);
        $startPlanet->addBuilding($hub, $now);

        // T-082e Resource-Buff für Day-1-Komfort:
        //   IRON_ORE   3000 — Tier-0-Bauten + Upgrades + Forschung
        //   COAL        800 — HUB/Forschung-Cost-Buffer
        //   COPPER_ORE  400 — RESEARCH_LAB + astronomy/shipbuilding/recycling
        //   SILICON     300 — RESEARCH_LAB + ftl_tier_1
        //   IRON_BAR    200 — shipbuilding-Forschung-Cost-Anteil
        //   W/F/O      1500 — ~30 Ticks Buffer bei 50 Pop, deckt bis Producer steht
        $boosts = [
            ResourceType::IRON_ORE->value => 3000,
            ResourceType::COAL->value => 800,
            ResourceType::COPPER_ORE->value => 400,
            ResourceType::SILICON->value => 300,
            ResourceType::IRON_BAR->value => 200,
            ResourceType::WATER->value => 1500,
            ResourceType::FOOD->value => 1500,
            ResourceType::OXYGEN->value => 1500,
        ];
        foreach ($boosts as $resVal => $amount) {
            $type = ResourceType::from($resVal);
            try {
                $startPlanet->getResource($type)->setAmount($amount);
            } catch (\Throwable) {
                $startPlanet->ensureResource($type)->setAmount($amount);
            }
        }

        $this->em->flush();
    }

    /**
     * T-082b: garantiert mindestens 1 AsteroidField + 1 Wormhole-Pair in der
     * Galaxy (für Salvage- und Travel-Demo). Falls Galaxy-Init bereits welche
     * generiert hat, no-op.
     */
    private function ensureDemoGalaxyContent(): void
    {
        $systems = $this->solarSystemRepository->findAll();
        if (count($systems) < 2) {
            return;
        }

        $hasAsteroid = false;
        $hasWormhole = false;
        $hasDebris = false;
        foreach ($this->poiRepository->findAll() as $poi) {
            if ($poi instanceof AsteroidField) {
                $hasAsteroid = true;
            }
            if ($poi instanceof Wormhole) {
                $hasWormhole = true;
            }
            if ($poi instanceof DebrisField) {
                $hasDebris = true;
            }
        }

        if (!$hasAsteroid) {
            // Asteroid auf erstem System (= Heimat-System)
            $asteroid = new AsteroidField(
                id: PoiId::generate(),
                solarSystem: $systems[0],
                name: 'Demo Asteroid Belt',
                contents: [
                    ResourceType::IRON_ORE->value => 2000,
                    ResourceType::COAL->value => 1000,
                ],
            );
            $systems[0]->addPoi($asteroid);
            $this->em->persist($asteroid);
        }

        if (!$hasDebris) {
            // T-021: kleines DebrisField im Heim-System für Recycling-Demo
            $debris = new DebrisField(
                id: PoiId::generate(),
                solarSystem: $systems[0],
                name: 'Demo Schlachtfeld',
                contents: [
                    ResourceType::DEBRIS_LOW->value => 6,
                    ResourceType::DEBRIS_MEDIUM->value => 3,
                ],
            );
            $systems[0]->addPoi($debris);
            $this->em->persist($debris);
        }

        if (!$hasWormhole) {
            // Wormhole-Pair zwischen System 0 und letztem System
            $sysA = $systems[0];
            $sysB = $systems[count($systems) - 1];
            $whA = new Wormhole(
                id: PoiId::generate(),
                solarSystem: $sysA,
                name: sprintf('Wurmloch %s ↔ %s', $sysA->getName(), $sysB->getName()),
                requiredTechSlug: 'ftl_warp',
            );
            $whB = new Wormhole(
                id: PoiId::generate(),
                solarSystem: $sysB,
                name: sprintf('Wurmloch %s ↔ %s', $sysB->getName(), $sysA->getName()),
                requiredTechSlug: 'ftl_warp',
            );
            $whA->pairWith($whB);
            $sysA->addPoi($whA);
            $sysB->addPoi($whB);
            $this->em->persist($whA);
            $this->em->persist($whB);
        }

        $this->em->flush();
    }
}
