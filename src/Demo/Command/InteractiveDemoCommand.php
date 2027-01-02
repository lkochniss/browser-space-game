<?php

declare(strict_types=1);

namespace App\Demo\Command;

use App\Battle\Command\AttackNestCommand;
use App\Building\Command\BuildBuildingCommand;
use App\Building\Exception\BuildingWithoutEffectException;
use App\Building\Command\UpgradeBuildingCommand;
use App\Building\Exception\InsufficientResourcesException as InsufficientBuildingResources;
use App\Ship\Command\RepairShipCommand;
use App\Ship\Service\RepairShipCommandService;
use App\Ship\Service\ShipBlueprintRegistry;
use App\Ship\Exception\InsufficientResourcesException as InsufficientShipResources;
use App\Probe\Exception\InsufficientResourcesException as InsufficientProbeResources;
use App\Research\Exception\InsufficientResearchResourcesException;
use App\Building\Model\Building;
use App\Building\Model\BuildOrder;
use App\Building\ValueObject\BuildingId;
use App\Building\Service\BuildBuildingCommandService;
use App\Building\Service\RepairBuildingCommandService;
use App\Building\Service\BuildingCostConfig;
use App\Building\Service\BuildingUnlockConfig;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Interface\CommandInterface;
use App\Common\Interface\ClockInterface;
use App\Demo\Service\DemoActionLogger;
use App\Demo\Service\DemoGoalChecker;
use App\Demo\Service\DemoSession;
use App\Demo\Service\StateSnapshotter;
use App\Demo\Exception\SelectionCancelledException;
use App\Building\Service\UpgradeBuildingCommandService;
use App\GameState\ValueObject\DurationLabel;
use App\Discovery\Repository\PlayerSystemDiscoveryRepository;
use App\Discovery\Service\SystemExplorationService;
use App\Research\Command\QueueResearchCommand;
use App\Research\Command\RemoveQueuedResearchCommand;
use App\Research\Command\StartResearchCommand;
use App\Research\Repository\ActiveResearchRepository;
use App\Research\Repository\PlayerResearchRepository;
use App\Research\Service\ResearchDurationConfig;
use App\Research\Service\ResearchQueueService;
use App\Research\Service\ResearchTree;
use App\Fleet\Command\CreateFleetCommand;
use App\Fleet\Command\DisbandFleetCommand;
use App\Fleet\Command\AbortFlightCommand;
use App\Fleet\Command\MoveFleetCommand;
use App\Fleet\Exception\InterSystemTravelLockedException;
use App\Fleet\Repository\FleetRepository;
use App\Fleet\Service\DriveService;
use App\Fleet\Service\FleetRouteService;
use App\Fleet\Service\FlightPlanner;
use App\Fleet\Service\MoveFleetCommandService;
use App\Fleet\ValueObject\ColonyFlight;
use App\Fleet\ValueObject\Drive;
use App\Fleet\ValueObject\FleetStatus;
use App\Fleet\ValueObject\FlightRoute;
use App\Fleet\ValueObject\FlightSegment;
use App\Fleet\ValueObject\FlightSegmentKind;
use App\Fleet\ValueObject\RouteName;
use App\GameState\Service\PlayerStatusService;
use App\GameState\Service\ProbeOverviewService;
use App\GameState\Service\NestOverviewService;
use App\GameState\Service\RefusalText;
use App\GameState\Service\ShipOptionService;
use App\GameState\Service\ShuttleOverviewService;
use App\GameState\ValueObject\BattleReport;
use App\GameState\Service\StargateOverviewService;
use App\GameState\ValueObject\ColonyProvision;
use App\GameState\ValueObject\ObjectLabel;
use App\GameState\ValueObject\HomeDistance;
use App\Tick\ValueObject\TimeStep;
use App\GameState\Service\StorageShortfallService;
use App\GameState\ValueObject\StorageShortfall;
use App\GameState\ValueObject\PlanetStatus;
use App\GameState\ValueObject\StorageLimitStatus;
use App\GameState\ValueObject\StorageStatus;
use App\Planet\Model\Planet;
use App\POI\Model\AsteroidField;
use App\POI\Model\DebrisField;
use App\POI\Model\PirateNest;
use App\POI\Model\Nebula;
use App\POI\Model\SpaceStation;
use App\POI\Model\Wormhole;
use App\POI\Repository\PoiRepository;
use App\Planet\Command\AbortColonyFlightCommand;
use App\Planet\Command\ColonizePlanetCommand;
use App\Planet\Command\DiscardStockCommand;
use App\Planet\Command\SetBulkSharesCommand;
use App\Planet\Command\SetStorageLimitCommand;
use App\Planet\Exception\InvalidBulkSharesException;
use App\Planet\Exception\InvalidStorageLimitException;
use App\Planet\Repository\PlanetRepository;
use App\Planet\Service\ColonizePlanetCommandService;
use App\Planet\ValueObject\CargoLanding;
use App\Probe\Service\ProbeCostConfig;
use App\Player\Model\Player;
use App\Player\Repository\PlayerRepository;
use App\Probe\Command\BuildProbeCommand;
use App\Probe\Command\LaunchProbeCommand;
use App\Probe\Model\Probe;
use App\Probe\Repository\ProbeRepository;
use App\Probe\ValueObject\ProbeId;
use App\Probe\ValueObject\ProbeType;
use App\Resource\Service\ResourceVolumeConfig;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Resource\ValueObject\StockOverflow;
use App\Ship\Command\BuildShipCommand;
use App\Ship\Command\LoadCargoCommand;
use App\Ship\Command\StartSalvageCommand;
use App\Ship\Command\StartShuttleCommand;
use App\Ship\Command\StopSalvageCommand;
use App\Ship\Service\SalvagePreviewService;
use App\Ship\ValueObject\SalvageLimit;
use App\Ship\ValueObject\SalvagePreview;
use App\Ship\Command\StopShuttleCommand;
use App\Ship\Command\UnloadCargoCommand;
use App\Ship\Command\JettisonCargoCommand;
use App\Ship\Repository\ShipRepository;
use App\Ship\Service\ShipCostConfig;
use App\Ship\ValueObject\FleetSupplies;
use App\Ship\ValueObject\ShipClass;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\Repository\SolarSystemRepository;
use App\SolarSystem\ValueObject\ClusterKind;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Stargate\Command\SetStargatePausedCommand;
use App\Stargate\Command\StartStargateStageCommand;
use App\Stargate\Service\StargateBonuses;
use App\Resource\Model\Resource;
use App\Tick\Service\ConstructionCompletionService;
use App\Tick\Service\TimeAdvanceService;
use App\Tick\Service\WorldLock;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ChoiceQuestion;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Process\Process;
use Throwable;
use App\Common\Service\DiscardChanges;
use App\Common\ValueObject\Rounding;
use DomainException;
use InvalidArgumentException;
use App\Research\Exception\ResearchLabMissingException;
use App\Probe\Exception\MissingProbeLabException;
use App\Ship\Exception\MissingShipyardException;

/**
 * T-082 Interactive Demo-CLI.
 *
 * Sandbox-Tool zum manuellen Üben aller bisher implementierten Game-Actions.
 * Nutzt eigene SQLite-File `var/demo.db` (via APP_ENV=demo).
 *
 * Aufruf: bin/console app:demo:run --env=demo
 *
 * Mit `--reset`: löscht Schema, neuer Player + Galaxy.
 * Sonst: continue mit existierendem State.
 */
#[AsCommand(
    name: 'app:demo:run',
    description: 'T-082 Demo-Sandbox: alle Aktionen als Auswahlmenü.',
)]
class InteractiveDemoCommand extends Command
{
    private const INVALID_ANSWER = 'Ungültige Eingabe: "%s".';

    /** T-383: Rückweg aus jeder Auswahl, Nummer 0 */
    private const BACK = 'Zurück';

    /** @var array<string, mixed> Set per action via setLastActionParams; reset before each loop iteration */
    private array $lastActionParams = [];

    /** T-169: nach Reset-Action gesetzter neuer Player; Main-Loop schwenkt um. */
    private ?Player $pendingPlayerSwap = null;

    /**
     * T-263: Planeten und Kosten der zuletzt versuchten Aktion, für den Lagerhinweis bei Ablehnung.
     *
     * @var array{list<Planet>, array<string, int>}|null
     */
    private ?array $attemptedCost = null;

    public function __construct(
        private readonly DemoSession $demoSession,
        private readonly ConstructionCompletionService $construction,
        private readonly TimeAdvanceService $timeAdvance,
        private readonly PlayerStatusService $statusService,
        private readonly ClockInterface $clock,
        private readonly PlayerRepository $playerRepository,
        private readonly PlanetRepository $planetRepository,
        private readonly ShipRepository $shipRepository,
        private readonly FleetRepository $fleetRepository,
        private readonly PoiRepository $poiRepository,
        private readonly SolarSystemRepository $solarSystemRepository,
        private readonly CommandBusInterface $bus,
        private readonly BuildingCostConfig $buildingCostConfig,
        private readonly ShipCostConfig $shipCostConfig,
        private readonly StargateBonuses $stargateBonuses,
        private readonly StargateOverviewService $stargateOverview,
        private readonly ProbeCostConfig $probeCostConfig,
        private readonly DemoGoalChecker $goalChecker,
        private readonly PlayerSystemDiscoveryRepository $discoveryRepository,
        private readonly DemoActionLogger $logger,
        private readonly StateSnapshotter $snapshotter,
        private readonly ResearchTree $researchTree,
        private readonly ResearchDurationConfig $researchDurationConfig,
        private readonly \App\Research\Service\StartResearchCommandService $startResearchService,
        private readonly \App\Crew\Repository\CrewRepository $crewRepository,
        private readonly ResearchQueueService $researchQueue,
        private readonly PlayerResearchRepository $playerResearchRepository,
        private readonly ActiveResearchRepository $activeResearchRepository,
        private readonly BuildBuildingCommandService $buildService,
        private readonly RepairBuildingCommandService $repairService,
        private readonly RepairShipCommandService $shipRepairs,
        private readonly ShipBlueprintRegistry $hulls,
        private readonly BuildingUnlockConfig $unlockConfig,
        private readonly StockLedger $stock,
        #[Autowire('%kernel.environment%')]
        private readonly string $kernelEnv,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        private readonly StorageShortfallService $storageShortfalls,
        private readonly DiscardChanges $discardChanges,
        private readonly FlightPlanner $flightPlanner,
        private readonly DriveService $drives,
        private readonly ColonizePlanetCommandService $colonize,
        private readonly MoveFleetCommandService $movement,
        private readonly FleetRouteService $routes,
        private readonly \App\Trade\Service\StrandedFleetService $strandedFleets,
        private readonly RefusalText $refusals,
        private readonly \App\Ship\Service\JettisonCargoCommandService $jettisonCargoService,
        private readonly \App\Planet\Service\DiscardStockCommandService $discardStockService,
        private readonly WorldLock $worldLock,
        private readonly SystemExplorationService $exploration,
        private readonly ProbeOverviewService $probeOverview,
        private readonly ProbeRepository $probeRepository,
        private readonly UpgradeBuildingCommandService $upgradeService,
        private readonly \App\GameState\Service\FleetOverviewService $fleetOverview,
        private readonly \App\GameState\Service\GalaxyOverviewService $galaxyOverview,
        private readonly NestOverviewService $nestOverview,
        private readonly ShipOptionService $shipOptions,
        private readonly ShuttleOverviewService $shuttles,
        private readonly SalvagePreviewService $salvagePreviews,
        private readonly \App\GameState\Service\SalvageOverviewService $salvageOverview,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('reset', null, InputOption::VALUE_NONE, 'Spielstand verwerfen und neu beginnen');
    }

    /**
     * T-168: Wenn Command aus dev/prod env gestartet wird, in Sub-Prozess mit
     * APP_ENV=demo + --env=demo neu aufrufen. setTty=true reicht stdin/stdout
     * an Child-Prozess durch → Choice-Loop bleibt interaktiv.
     */
    private function reexecInDemoEnv(InputInterface $input, OutputInterface $output, SymfonyStyle $io): int
    {
        $args = [PHP_BINARY, $this->projectDir . '/bin/console', 'app:demo:run', '--env=demo'];
        if ($input->getOption('reset')) {
            $args[] = '--reset';
        }
        if (!$input->isInteractive()) {
            $args[] = '--no-interaction';
        }

        $io->note(sprintf('Automatischer Wechsel von %s nach demo (die Demo nutzt ihre eigene SQLite-Datei var/demo.db).', $this->kernelEnv));

        $process = new Process($args, $this->projectDir, ['APP_ENV' => 'demo']);
        $process->setTimeout(null);

        if (Process::isTtySupported() && $input->isInteractive()) {
            $process->setTty(true);
            $process->run();
        } else {
            // Fallback ohne TTY — Output direkt durchreichen (für --no-interaction
            // smoke-tests + non-tty-CI).
            $process->run(function (string $type, string $buffer) use ($output): void {
                $output->write($buffer);
            });
        }

        return $process->getExitCode() ?? Command::FAILURE;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Browser Space Game — Demo-Sandbox');

        // T-168 Auto-Switch: Demo-Command MUSS in demo-Env laufen (eigene SQLite-DB).
        // Falls anders gestartet → in Sub-Prozess mit korrektem Env neu aufrufen
        // (cleanes Re-Exec via Symfony\Process).
        if ($this->kernelEnv !== 'demo') {
            return $this->reexecInDemoEnv($input, $output, $io);
        }

        $reset = (bool) $input->getOption('reset');
        $player = $this->setupSession($io, $reset);

        $io->success(sprintf('Demo gestartet für %s (Uhr: %s)', ObjectLabel::player($player), $this->clock->now()->format('Y-m-d H:i:s')));

        // Main Menue Loop
        while (true) {
            $action = $this->choose($io, 'Aktion', $this->menuOptions(), 'Status');
            $this->lastActionParams = [];
            $this->attemptedCost = null;
            $error = null;
            $success = true;

            try {
                // T-044: Während der Menüauswahl kann der Hintergrundlauf getickt haben.
                $this->discardChanges->__invoke();
                $player = $this->playerRepository->find($player->getId()) ?? $player;
                // T-313: Was seit der letzten Aktion fertig wurde, gilt schon für diese.
                $this->construction->complete($player->getPlanets());
                $this->showOverflow($io, $this->stock->pullOverflow());
                $continue = match ($action) {
                    'Status' => $this->showStatus($io, $player),
                    'Ziele' => $this->showGoals($io, $player),
                    'Galaxie' => $this->showGalaxy($io, $player),
                    'Log anzeigen' => $this->exportLog($io),
                    'Gebäude bauen' => $this->buildBuilding($io, $player),
                    'Gebäude ausbauen' => $this->upgradeBuilding($io, $player),
                    'Bau abbrechen' => $this->cancelBuild($io, $player),
                    'Bauauftrag entfernen' => $this->removeBuildOrder($io, $player),
                    'Gebäude abreißen' => $this->demolishBuilding($io, $player),
                    'Gebäude reparieren' => $this->repairBuilding($io, $player),
                    'Lagergrenzen' => $this->setStorageLimit($io, $player),
                    'Schüttgut aufteilen' => $this->setBulkShares($io, $player),
                    'Bestand abwerfen' => $this->discardStock($io, $player),
                    'Schiff bauen' => $this->buildShip($io, $player),
                    'Schiff reparieren' => $this->repairShip($io, $player),
                    'Sonde bauen' => $this->buildProbe($io, $player),
                    'Sonde losschicken' => $this->launchProbe($io, $player),
                    'Flotte bilden' => $this->createFleet($io, $player),
                    'Flug starten' => $this->moveFleet($io, $player),
                    'Flug abbrechen' => $this->abortFlight($io, $player),
                    'Flotte auflösen' => $this->disbandFleet($io, $player),
                    'Fracht laden' => $this->loadCargo($io, $player),
                    'Fracht entladen' => $this->unloadCargo($io, $player),
                    'Fracht abwerfen' => $this->jettisonCargo($io, $player),
                    'Passagiere einladen' => $this->loadPassengers($io, $player),
                    'Passagiere ausladen' => $this->unloadPassengers($io, $player),
                    'Bergung starten' => $this->startSalvage($io, $player),
                    'Bergung beenden' => $this->stopSalvage($io, $player),
                    'Pendelbergung starten' => $this->startShuttle($io, $player),
                    'Pendelbergung beenden' => $this->stopShuttle($io, $player),
                    'Piratennest angreifen' => $this->attackNest($io, $player),
                    'Planet kolonisieren' => $this->colonizePlanet($io, $player),
                    'Kolonieflug abbrechen' => $this->abortColonyFlight($io, $player),
                    'Zeit vorspulen' => $this->tickForward($io, $player),
                    'Forschung' => $this->doResearch($io, $player),
                    'Forschung vormerken' => $this->doResearch($io, $player, queue: true),
                    'Vormerkung entfernen' => $this->removeQueuedResearch($io, $player),
                    'Sternentor' => $this->manageStargate($io, $player),
                    'Captain ausbilden' => $this->trainCaptain($io, $player),
                    'Captain zuweisen' => $this->assignCaptain($io, $player),
                    'Captain fördern' => $this->boostCaptain($io, $player),
                    'Herkunft wählen' => $this->setBackground($io, $player),
                    'Demo zurücksetzen' => $this->resetSession($io, $player),
                    'Beenden' => false,
                    default => true,
                };
            } catch (SelectionCancelledException) {
                $this->lastActionParams['cancelled'] = true;
                $continue = true;
            } catch (Throwable $e) {
                $error = implode(' ', [$e->getMessage(), ...$this->storageHints($e)]);
                // T-280: Ablehnungen stehen hier auf Deutsch, das Log behält die Meldung mit der ID.
                $message = [sprintf('Fehler: %s', $e instanceof DomainException
                    ? implode(' ', [$this->refusals->for($e), ...$this->storageHints($e)])
                    : $error)];
                $origin = $this->unexpectedOrigin($e);
                if ($origin !== null) {
                    $message[] = $origin;
                    $error .= ' [' . $origin . ']';
                }
                $io->error($message);
                $this->discardChanges->__invoke();
                $continue = true;
                $success = false;
            }

            // T-213, T-313: Eine gescheiterte Aktion hat selbst nichts gebucht. Bauten, die vor ihr
            // fertig wurden, sind aber verbucht, ihr Verlust wird auch dann gemeldet.
            if (!$success) {
                $this->stock->discardOverflow();
            }
            $this->showOverflow($io, $this->stock->pullOverflow());

            // T-169: Wenn Reset-Action neuen Player gebootstrapped hat, schwenken
            // statt den alten (gelöschten) per-ID nachladen — alte ID existiert nicht mehr.
            if ($this->pendingPlayerSwap !== null) {
                $player = $this->pendingPlayerSwap;
                $this->pendingPlayerSwap = null;
            } else {
                // Reload Player after potential mutation/clear
                $player = $this->playerRepository->find($player->getId());
                if ($player === null) {
                    $io->warning('Den Spieler gibt es nicht mehr, die Demo endet.');

                    return Command::SUCCESS;
                }
            }

            // T-082d: Action-Log nach jeder Iteration. Read-only-Actions (Status/Goals/
            // Galaxy/Export Log) werden bewusst auch geloggt — sind günstig + zeigen
            // KI späteren Spielfluss ("User hat zwischen 2 Tick-Advances 3× Status geprüft").
            if ($action !== 'Beenden') {
                try {
                    $snapshot = $this->snapshotter->snapshot($player);
                    $this->logger->log($action, $this->lastActionParams, $snapshot, $success, $error);
                } catch (Throwable $logException) {
                    // Log-Failure darf Demo nicht crashen
                    $io->warning(sprintf('Log konnte nicht geschrieben werden: %s', $logException->getMessage()));
                }
            }

            if ($continue === false) {
                break;
            }
        }

        $io->success('Bis bald.');

        return Command::SUCCESS;
    }

    /**
     * T-044: Zwischen Auswahl und Ausführung kann der Hintergrundlauf ticken. Die Aktion lädt deshalb unter
     * der Weltsperre neu. Was die Konsole vorher geladen hat, zeigt danach weiter den alten Stand: für die
     * Ausgabe den Rückgabewert nehmen.
     *
     * @template T of mixed
     * @param CommandInterface<T> $command
     * @return T
     */
    private function dispatch(CommandInterface $command): mixed
    {
        return $this->worldLock->run(fn (): mixed => $this->bus->dispatch($command));
    }

    private function refusal(?DomainException $cause): ?string
    {
        return $cause === null ? null : $this->refusals->for($cause);
    }

    /**
     * T-242: Klasse und Stelle für alles, was keine fachliche Ablehnung ist.
     */
    private function unexpectedOrigin(Throwable $e): ?string
    {
        $class = $e::class;
        if ($e instanceof DomainException || (str_starts_with($class, 'App\\') && str_contains($class, '\\Exception\\'))) {
            return null;
        }
        $root = dirname(__DIR__, 3) . '/';
        $file = str_starts_with($e->getFile(), $root) ? substr($e->getFile(), strlen($root)) : $e->getFile();

        return sprintf('%s in %s:%d', $class, $file, $e->getLine());
    }

    /**
     * @return list<string>
     */
    private function menuOptions(): array
    {
        return [
            'Status',
            'Ziele',
            'Galaxie',
            'Log anzeigen',
            'Gebäude bauen',
            'Gebäude ausbauen',
            'Bau abbrechen',
            'Bauauftrag entfernen',
            'Gebäude abreißen',
            'Gebäude reparieren',
            'Lagergrenzen',
            'Schüttgut aufteilen',
            'Bestand abwerfen',
            'Schiff bauen',
            'Schiff reparieren',
            'Sonde bauen',
            'Sonde losschicken',
            'Flotte bilden',
            'Flug starten',
            'Flug abbrechen',
            'Flotte auflösen',
            'Fracht laden',
            'Fracht entladen',
            'Fracht abwerfen',
            'Passagiere einladen',
            'Passagiere ausladen',
            'Bergung starten',
            'Bergung beenden',
            'Pendelbergung starten',
            'Pendelbergung beenden',
            'Piratennest angreifen',
            'Planet kolonisieren',
            'Kolonieflug abbrechen',
            'Zeit vorspulen',
            'Forschung',
            'Forschung vormerken',
            'Vormerkung entfernen',
            'Sternentor',
            'Captain ausbilden',
            'Captain zuweisen',
            'Captain fördern',
            'Herkunft wählen',
            'Demo zurücksetzen',
            'Beenden',
        ];
    }

    private function setupSession(SymfonyStyle $io, bool $reset): Player
    {
        $schemaExists = $this->demoSession->schemaExists();
        // Mit --reset nicht lesen: ein veralteter Spielstand soll sich verwerfen lassen.
        $player = $reset ? null : $this->demoSession->findPlayer();

        if ($player !== null) {
            $io->note(sprintf('Spielstand von %s wird fortgesetzt. Neu beginnen mit --reset.', ObjectLabel::player($player)));

            return $player;
        }

        $io->section('Einrichtung');
        if (!$schemaExists) {
            $io->text('Die Datenbank ist leer, sie wird angelegt ...');
        } elseif ($reset) {
            $io->text('Der Spielstand wird zurückgesetzt ...');
        } else {
            $io->text('Erster Start, ein neuer Spielstand wird angelegt ...');
        }
        // T-082d: existierendes Action-Log nach .bak verschieben damit Vorgeschichte erhalten bleibt
        $backup = $this->logger->backupOnReset();
        if ($backup !== null) {
            $io->text(sprintf('Bisheriges Demo-Log gesichert als %s', basename($backup)));
        }

        return $reset ? $this->demoSession->reset() : $this->demoSession->getOrCreatePlayer();
    }

    private function showStatus(SymfonyStyle $io, Player $player): bool
    {
        $status = $this->statusService->getStatus($player->getId());

        $io->section(sprintf('Status — %s — Uhr: %s', ObjectLabel::player($player), $status->now->format('Y-m-d H:i:s')));
        $io->text(sprintf('Planeten: <info>%d/%d</info>', $status->planetsUsed, $status->planetCap));
        $drives = $this->drives->drivesOf($player);
        $driveLabel = static fn (Drive $drive): string => sprintf(
            '%s (Tempo ×%.2f, Verbrauch %.1f %%)',
            $drive->type->getLabel(),
            $drive->getSpeedMultiplier(),
            $drive->getConsumptionPermille() / 10,
        );
        $io->text(sprintf('Antriebe: im System %s, zwischen Systemen %s', $driveLabel($drives->system), $drives->interstellar === null
            ? sprintf('keiner (braucht die Forschung %s)', $this->researchName('ftl_hyperdrive'))
            : sprintf('%s, reicht %d Schritte', $driveLabel($drives->interstellar), $drives->interstellar->type->getMaxSystemRange())));

        foreach ($status->planets as $planet) {
            $model = $this->planetOf($player, $planet->id);
            $io->text(sprintf('<info>Planet</info> %s [%s]', $this->planetLabel($model), $planet->size->getLabel()));
            $io->text(sprintf('  Bevölkerung: %d/%d (gebunden %d)', $planet->populationTotal, $planet->populationCap, $planet->populationAssigned));
            if ($planet->isWorkforceLow()) {
                $io->text(sprintf(
                    '  <fg=red>[ARBEITERMANGEL: %sFörderung und Verarbeitung bei %d%%]</>',
                    $planet->workerDemand > 0 ? sprintf('%d von %d Arbeitern, ', $planet->populationTotal, $planet->workerDemand) : '',
                    (int) Rounding::floor($planet->workforceRatio * 100),
                ));
            }

            if ($planet->resources !== []) {
                $resourceLines = [];
                foreach ($planet->resources as $type => $amount) {
                    $resourceLines[] = sprintf('%s=%d', ResourceType::from($type)->getLabel(), $amount);
                }
                $io->text('  Rohstoffe: ' . implode(', ', $resourceLines));
            }
            // T-257: Belegung je Lagerart
            $io->text('  Lager: ' . implode(', ', array_map($this->storageLabel(...), $planet->storages)));
            // T-257: Grenzen der Rohstoffe, die es hier gibt oder für die der Spieler eine gesetzt hat
            $limits = array_filter(
                $planet->storageLimits,
                static fn (StorageLimitStatus $limit): bool => $limit->custom || isset($planet->resources[$limit->resource->value]),
            );
            if ($limits !== []) {
                $io->text('  Lagergrenzen: ' . implode(', ', array_map($this->storageLimitLabel(...), $limits)));
            }

            if ($planet->buildings !== []) {
                $bLines = [];
                foreach ($planet->buildings as $b) {
                    $bLines[] = sprintf(
                        '%s (%s)%s%s',
                        ObjectLabel::building($model->getBuildings()->findFirst(static fn (int $i, Building $m): bool => (string) $m->getId() === $b->id)),
                        $b->demolishAt !== null ? 'Abriss läuft' : ($b->ready ? 'fertig' : 'im Bau'),
                        isset($planet->supplyPercent[$b->type->value]) ? sprintf(' [Ertrag %d %%]', $planet->supplyPercent[$b->type->value]) : '',
                        $b->condition < 100 ? sprintf(' <fg=yellow>[Zustand %d %%]</>', $b->condition) : '',
                    );
                }
                $io->text('  Gebäude: ' . implode(', ', $bLines));
            }
            $this->showBuildQueue($io, $planet);
            $io->text(sprintf('  Bauplätze: %d/%d', $planet->buildingSlotsUsed, $planet->buildingSlotCap));
            // T-065: Throttle-Tag bei Unter-Versorgung
            $powerLine = sprintf('  Strom: %d/%d (Quote %.2f)', $planet->powerProduced, $planet->powerConsumed, $planet->powerRatio);
            if ($planet->isPowerLow()) {
                $powerLine .= sprintf(' <fg=red>[STROMMANGEL — Quote %.2f]</>', $planet->powerRatio);
            }
            $io->text($powerLine);
            $this->showSupplyWarnings($io, $planet);
        }

        $this->showResearchQueue($io, $player);

        $playerFleets = array_filter(
            $this->fleetRepository->findAll(),
            fn ($f) => $f->getPlayer()->getId()->equals($player->getId()),
        );

        // Ships: auf eigenen Planeten und in Flotten (unterwegs oder an fremden Planeten)
        $ships = [];
        foreach ($this->collectPlayerShips($player) as $ship) {
            $ships[(string) $ship->getId()] = $ship;
        }
        foreach ($playerFleets as $f) {
            foreach ($f->getShips() as $ship) {
                $ships[(string) $ship->getId()] = $ship;
            }
        }
        $now = $this->clock->now();
        $shipLines = [];
        foreach ($ships as $ship) {
            $fleet = $ship->getFleet();
            $extra = '';
            if ($ship->isSalvaging()) {
                $extra = sprintf(' [birgt %s]', $ship->getSalvageResourceType()?->getLabel() ?? 'Rohstoffe');
                $limit = $this->salvageOverview->limitOf($ship, $now);
                $extra .= $limit === null ? '' : ' ' . $limit;
            }
            $shuttle = $this->shuttles->statusOf($ship);
            if ($shuttle !== null) {
                $extra .= sprintf(' [%s]', $shuttle->describe());
            }
            if ($fleet !== null) {
                $extra .= sprintf(' [%s]', ObjectLabel::fleet($fleet));
            }
            $extra .= ' ' . $this->hullLabel($ship);
            try {
                $reserve = $this->flightPlanner->reserveOf($ship);
                $extra .= $reserve > 0 ? sprintf(' [hier kein Tanken, je %d Vorrat für den Rückweg behalten]', $reserve) : '';
            } catch (InterSystemTravelLockedException) {
                $extra .= sprintf(' [ohne %s kein Rückweg]', $this->researchName('ftl_hyperdrive'));
            }
            if ($ship->getColonySupplies() !== []) {
                $supplies = [];
                foreach ($ship->getColonySupplies() as $resource => $amount) {
                    $supplies[] = sprintf('%s=%d', ResourceType::from($resource)->getLabel(), $amount);
                }
                $extra .= sprintf(' [Siedlervorräte %s]', implode(', ', $supplies));
            }
            // Abgebucht wird bei der Ankunft, angezeigt wird der Stand von jetzt.
            $used = $fleet?->isInTransit() === true ? $fleet->getUsedSupplies($now) : 0;
            $shipLines[] = sprintf(
                '  %s (Fracht %d/%d m³, Tank %d von %d)%s',
                ObjectLabel::ship($ship),
                FleetSupplies::cargoAt($ship, $now)->usedVolume(),
                $ship->getCargoVolumeCapacity(),
                max(0, $ship->getTankTicks() - $used),
                $drives->tankTicks($ship->getType()),
                $extra,
            );
        }
        if ($shipLines !== []) {
            $io->text('Schiffe:');
            foreach ($shipLines as $l) {
                $io->text($l);
            }
        }

        // Fleets
        if ($playerFleets !== []) {
            $io->text('Flotten:');
            foreach ($playerFleets as $f) {
                $statusInfo = $f->isInTransit() ? 'unterwegs' : 'angedockt';
                if ($f->isInTransit() && $f->getArrivedAt() !== null) {
                    $statusInfo .= sprintf(' (Ankunft %s)', $f->getArrivedAt()->format('Y-m-d H:i:s'));
                }
                $mission = match ($f->getColonyFlight()) {
                    ColonyFlight::OUTBOUND => sprintf(' — gründet eine Kolonie auf %s', $this->planetLabel($f->getDestination())),
                    ColonyFlight::RETURNING => sprintf(' — Kolonieschiff kehrt nach %s zurück, Ziel war nicht frei oder der Flug wurde abgebrochen', $this->planetLabel($f->getTargetPlanet())),
                    null => '',
                };
                $io->text(sprintf('  %s [%s] Schiffe=%d%s', ObjectLabel::fleet($f), $statusInfo, $f->getShips()->count(), $mission . $this->routeLabel($f)));
                $this->emergencyWarning($io, $f, $now);
            }
        }

        $probes = $this->probeOverview->probes($player);
        if ($probes !== []) {
            $io->text('Sonden:');
            foreach ($probes as $probe) {
                $io->text('  ' . $this->probeLabel($probe));
            }
        }

        // POIs in player's systems
        $systemIds = [];
        foreach ($player->getPlanets() as $planet) {
            $sys = $planet->getSolarSystem();
            if ($sys !== null) {
                $systemIds[$sys->getId()->__toString()] = $sys;
            }
        }
        $poiLines = [];
        foreach ($systemIds as $sys) {
            foreach ($this->poiRepository->findBySolarSystem($sys) as $poi) {
                $detail = $this->poiDetail($poi, $player);
                $poiLines[] = sprintf('  [%s] %s (%s) — %s', $sys->getName(), ObjectLabel::poi($poi), $detail, $poi->getName() ?? '');
            }
        }
        if ($poiLines !== []) {
            $io->text('POIs:');
            foreach ($poiLines as $l) {
                $io->text($l);
            }
        }

        return true;
    }

    /**
     * T-213: Hinweis, was wegen vollen Lagers verfallen ist.
     *
     * @param list<StockOverflow> $overflow
     */
    private function showOverflow(SymfonyStyle $io, array $overflow): void
    {
        if ($overflow === []) {
            return;
        }

        $lines = array_map(
            fn (StockOverflow $lost): string => sprintf(
                '%d %s auf Planet %s',
                $lost->amount,
                $lost->resource->getLabel(),
                $this->planetLabel($this->planetRepository->find($lost->planetId)),
            ),
            $overflow,
        );
        $io->warning(['Lager voll, Überschuss verfallen:', ...$lines]);
        $this->lastActionParams['storage_overflow'] = $lines;
    }

    private function exportLog(SymfonyStyle $io): bool
    {
        $io->section('Aktions-Log der Demo');

        $path = $this->logger->getLogPath();
        $count = $this->logger->lineCount();

        $io->text(sprintf('Log-Pfad: <info>%s</info>', $path));
        $io->text(sprintf('Einträge: <info>%d</info>', $count));

        if ($count === 0) {
            $io->note('Noch keine Einträge.');

            return true;
        }

        $tail = $this->logger->readLast(20);
        $io->newLine();
        $io->text(sprintf('Letzte %d Einträge (kompakt):', count($tail)));
        $io->newLine();

        // T-343: Parameter und Meldungen stehen technisch (Enum-Werte) in der Datei, hier nicht.
        foreach ($tail as $entry) {
            $ok = ($entry['success'] ?? true) ? '<info>OK</info>' : '<error>Fehler</error>';
            $io->text(sprintf(
                '  [%s] [Uhr %s] %s %s',
                $entry['ts'] ?? '?',
                $entry['snapshot']['clock_now'] ?? '?',
                $ok,
                $entry['action'] ?? '?',
            ));
        }

        $io->newLine();
        $io->note('Das volle Log mit allen Details: `cat ' . $path . '` (zum Beispiel für eine KI zum Abstimmen).');

        return true;
    }

    private function showGoals(SymfonyStyle $io, Player $player): bool
    {
        $io->section('Ziele der Demo');

        $goals = $this->goalChecker->check($player);
        $done = 0;
        foreach ($goals as $g) {
            $marker = $g->completed ? '<info>✓</info>' : '<comment>✗</comment>';
            if ($g->completed) {
                $done++;
            }
            $io->text(sprintf('  %s %s — %s', $marker, $g->label, $g->progressHint));
        }
        $io->newLine();
        $io->text(sprintf('Fortschritt: <info>%d/%d</info> Ziele erledigt.', $done, count($goals)));

        return true;
    }

    private function showGalaxy(SymfonyStyle $io, Player $player): bool
    {
        $io->section('Galaxie');

        $allSystems = $this->solarSystemRepository->findAll();
        if ($allSystems === []) {
            $io->note('Die Galaxie hat keine Sonnensysteme.');

            return true;
        }

        // T-018: nur entdeckte Systeme zeigen, T-363: Planeten nur in erkundeten
        $unexplored = $this->unexploredSystems($player);
        $discoveredIds = $unexplored + $this->exploration->exploredSystems($player);

        $systems = array_filter(
            $allSystems,
            fn ($s) => isset($discoveredIds[$s->getId()->__toString()]),
        );
        // T-370: Außencluster findet kein Teleskop.
        $undiscoveredCount = count(array_filter(
            $allSystems,
            static fn (SolarSystem $s): bool => $s->getCluster() === ClusterKind::START && !isset($discoveredIds[(string) $s->getId()]),
        ));

        if ($systems === []) {
            $io->note('Noch keine Systeme entdeckt. Ein Teleskop deckt welche auf.');

            return true;
        }

        if ($undiscoveredCount > 0) {
            $io->text(sprintf('<comment>%d unbekannte System(e)</comment> — Teleskop bauen für mehr Sicht.', $undiscoveredCount));
            $io->newLine();
        }

        foreach ($systems as $system) {
            if (isset($unexplored[(string) $system->getId()])) {
                $io->text(sprintf('<info>System</info> %s%s', $system->getName(), $this->distanceLabel($player, $system)));
                $probe = $this->probeRepository->findUnderwayTo($player, $system);
                $io->text($probe === null
                    ? '  Nicht erkundet. Eine Systemsonde zeigt die Planeten (Sonde losschicken).'
                    : sprintf('  Nicht erkundet. %s.', $this->probeLabel($probe)));
                $io->newLine();
                continue;
            }
            $planets = $system->getPlanets()->toArray();
            $pois = $this->poiRepository->findBySolarSystem($system);

            $io->text(sprintf('<info>System</info> %s%s', $system->getName(), $this->distanceLabel($player, $system)));

            // Planets
            foreach ($planets as $planet) {
                $owner = $planet->getPlayer();
                $ownerLabel = $owner === null
                    ? sprintf('<comment>%s</comment>', ObjectLabel::free($planet))
                    : ($owner->getId()->equals($player->getId()) ? '<info>eigen</info>' : 'fremd');
                $io->text(sprintf('  Planet %s [%s] — %s', $this->planetLabel($planet), $planet->getSize()->getLabel(), $ownerLabel));
                $demand = $this->galaxyOverview->colonyDemand($player, $planet);
                if ($demand !== []) {
                    $io->text(sprintf('    Bedarf einer Kolonie (Bestand der Heimat): %s. Ohne Tankfüllung, die kommt beim Flug dazu.', implode(', ', array_map(
                        static fn (ColonyProvision $item): string => sprintf('%d %s (%d)', $item->required, $item->resource, $item->inStock),
                        $demand,
                    ))));
                }
            }

            // POIs
            foreach ($pois as $poi) {
                $detail = $this->poiDetail($poi, $player);
                if ($poi instanceof Wormhole) {
                    $detail .= sprintf(', Gegenstück %s', $poi->getTwin() === null ? '?' : ObjectLabel::poi($poi->getTwin()));
                }
                $io->text(sprintf('  POI %s — %s', ObjectLabel::poi($poi), $detail));
            }

            $io->newLine();
        }

        return true;
    }

    private function buildBuilding(SymfonyStyle $io, Player $player): bool
    {
        $planet = $this->choosePlayerPlanet($io, $player);
        if ($planet === null) {
            return true;
        }

        $choices = [];
        foreach (BuildingType::cases() as $bt) {
            try {
                $cost = $this->buildingCostConfig->getCost($bt, currentLevel: 0);
                $costParts = [];
                foreach ($cost->resources as $rType => $amount) {
                    $costParts[] = sprintf('%d %s', $amount, ResourceType::from($rType)->getLabel());
                }
                $costParts[] = sprintf('%d Bevölkerung', $cost->populationCost);
                $costStr = implode(', ', $costParts);
            } catch (\Throwable) {
                $costStr = 'keine Kosten hinterlegt';
            }

            // T-362: Wirkungslos hier, auch wenn es schon steht
            $withoutEffect = BuildingWithoutEffectException::find($planet, $bt);
            if ($withoutEffect !== null) {
                $choices[$bt->value] = sprintf('🔒 %s (%s) — %s', $bt->getLabel(), $costStr, $this->refusals->for($withoutEffect));
                continue;
            }

            // T-331: Die Heimat zählt schon als Raumhafen
            if ($bt === BuildingType::SPACEPORT && $planet->isHomePlanet()) {
                $choices[$bt->value] = sprintf('✓ %s (der Heimatplanet zählt schon als einer)', $bt->getLabel());
                continue;
            }

            // T-170: Tech-Tree-Lock anzeigen
            $unlock = $this->unlockConfig->requiredResearch($bt);
            if ($unlock !== null && !$this->buildService->isUnlockedFor($player, $bt)) {
                $choices[$bt->value] = sprintf(
                    '🔒 %s (%s) — erfordert %s Stufe %d',
                    $bt->getLabel(),
                    $costStr,
                    $this->researchName($unlock['slug']),
                    $unlock['level'],
                );
            } elseif ($bt->isUnique() && $planet->hasBuildingOfType($bt)) {
                // T-171: Unique bereits gebaut → Hint auf Upgrade
                $choices[$bt->value] = sprintf(
                    '✓ %s (einmalig, gebaut oder eingereiht%s)',
                    $bt->getLabel(),
                    $bt->isMaxLevel(1) ? '' : ' — Gebäude ausbauen',
                );
            } elseif (($siteBlocker = $this->buildService->findSiteBlocker($planet, $bt, $this->clock->now())) !== null) {
                // T-340: Minen und Industriekomplex schließen sich aus
                $choices[$bt->value] = sprintf('🔒 %s (%s) — %s', $bt->getLabel(), $costStr, $this->refusals->for($siteBlocker));
            } else {
                $sizeNote = $bt->getSlotSize() > 1 ? sprintf(', %d Bauplätze', $bt->getSlotSize()) : '';
                $choices[$bt->value] = sprintf('%s (%s%s)', $bt->getLabel(), $costStr, $sizeNote);
            }
            if (!($bt->isUnique() && $planet->hasBuildingOfType($bt))) {
                $choices[$bt->value] .= $this->storageMarker([$planet], $this->buildingResourceCost($bt, 0));
            }
        }
        $io->listing(array_map(
            static fn (BuildingType $type): string => sprintf('%s: %s', $type->getLabel(), $type->getDescription()),
            BuildingType::cases(),
        ));
        $enumValue = $this->pick($io, 'Gebäudetyp', $choices, $this->names(BuildingType::cases()));
        $this->lastActionParams = [
            'planet_id' => (string) $planet->getId(),
            'building_type' => (string) $enumValue,
        ];
        $buildingType = BuildingType::from((string) $enumValue);
        $storageKind = $this->chooseStorageKind($io, $planet, $buildingType);
        $this->attemptedCost = [[$planet], $this->buildingResourceCost($buildingType, 0)];
        $result = $this->dispatch(new BuildBuildingCommand($planet->getId(), $buildingType, $storageKind));
        $io->success(sprintf(
            '%s: %s auf %s',
            $result instanceof BuildOrder ? 'Bau eingereiht' : 'Bau gestartet',
            $buildingType->getLabel(),
            $this->planetLabel($planet),
        ));

        return true;
    }

    /**
     * @return array<string, int>
     */
    private function buildingResourceCost(BuildingType $type, int $currentLevel): array
    {
        try {
            return $this->buildingCostConfig->getCost($type, currentLevel: $currentLevel)->resources;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * T-263: Kennzeichen im Auswahlmenü, leer wenn Bestand oder Lagergrenze die Kosten decken (T-385).
     *
     * @param list<Planet> $planets
     * @param array<string, int> $cost
     */
    private function storageMarker(array $planets, array $cost): string
    {
        $parts = array_map(
            static fn (StorageShortfall $s): string => sprintf('%s %d', $s->resource->getLabel(), $s->limit),
            $this->storageShortfalls->find($planets, $cost, $this->clock->now(), onlyMissing: true),
        );

        return $parts === [] ? '' : sprintf(' [über Lagergrenze: %s]', implode(', ', $parts));
    }

    /**
     * T-263: Was zu tun ist, wenn eine Aktion an Rohstoffen scheitert, die die Grenze nicht zulässt.
     *
     * @return list<string>
     */
    private function storageHints(Throwable $e): array
    {
        $missing = $e instanceof InsufficientBuildingResources || $e instanceof InsufficientShipResources
            || $e instanceof InsufficientProbeResources || $e instanceof InsufficientResearchResourcesException;
        if (!$missing || $this->attemptedCost === null) {
            return [];
        }
        [$planets, $cost] = $this->attemptedCost;

        return array_map(
            static fn (StorageShortfall $s): string => $s->hint($s->resource->getLabel()),
            $this->storageShortfalls->find($planets, $cost, $this->clock->now(), onlyMissing: true),
        );
    }

    /**
     * T-257: Fragt beim Depot, welche Lagerart die neue Stufe vergrößert.
     */
    private function chooseStorageKind(SymfonyStyle $io, Planet $planet, BuildingType $type): ?StorageKind
    {
        if ($type !== BuildingType::DEPOT) {
            return null;
        }

        $now = $this->clock->now();
        $choices = [];
        foreach (StorageKind::cases() as $kind) {
            $choices[$kind->value] = $this->storageLabel(new StorageStatus(
                $kind,
                $planet->getStorageVolumeUsed($kind),
                $planet->getStorageVolumeCapacity($kind, $now),
            ));
        }
        $kind = StorageKind::from($this->pick(
            $io,
            sprintf('Lagerart (+%d m³)', BuildingType::DEPOT_VOLUME_PER_LEVEL),
            $choices,
            $this->names(StorageKind::cases()),
        ));
        $this->lastActionParams['storage_kind'] = $kind->value;

        return $kind;
    }

    private function storageLabel(StorageStatus $storage): string
    {
        return sprintf('%s %d/%d m³', $storage->kind->getLabel(), $storage->used, $storage->capacity);
    }

    private function storageLimitLabel(StorageLimitStatus $limit): string
    {
        return sprintf('%s %d %% (%d/%d)', $limit->resource->getLabel(), $limit->percent, $limit->amount, $limit->limit);
    }

    /**
     * T-257: Bis zu welchem Anteil der Lagerart ein Rohstoff produziert wird. Für Schüttgut gilt `setBulkShares()`.
     */
    private function setStorageLimit(SymfonyStyle $io, Player $player): bool
    {
        $planet = $this->choosePlayerPlanet($io, $player);
        if ($planet === null) {
            return true;
        }

        $choices = [];
        foreach ($this->statusService->getStatus($player->getId())->planets as $status) {
            if ($status->id !== (string) $planet->getId()) {
                continue;
            }
            foreach ($status->storageLimits as $limit) {
                // T-357: Schüttgut wird nur im Ganzen verteilt.
                if ($limit->resource->getStorageKind() !== StorageKind::BULK) {
                    $choices[$limit->resource->value] = $this->storageLimitLabel($limit);
                }
            }
        }
        $resource = ResourceType::from($this->pick($io, 'Rohstoff', $choices, $this->names(array_map(ResourceType::from(...), array_keys($choices)))));
        $answer = trim((string) $io->ask(
            sprintf('Grenze in %% von %s (0-100)', $resource->getStorageKind()->getLabel()),
            (string) $planet->getStorageLimitPercent($resource),
        ));
        $this->lastActionParams = [
            'planet_id' => (string) $planet->getId(),
            'resource' => $resource->value,
            'percent' => $answer,
        ];
        $percent = filter_var($answer, FILTER_VALIDATE_INT);
        if ($percent === false) {
            throw new InvalidStorageLimitException($answer);
        }

        $this->dispatch(new SetStorageLimitCommand($player->getId(), $planet->getId(), $resource, $percent));
        $io->success(sprintf('%s wird bis %d %% von %s produziert.', $resource->getLabel(), $percent, $resource->getStorageKind()->getLabel()));

        return true;
    }

    /** T-357: Fragt den Anteil jedes Schüttgut-Stoffs ab, die Summe läuft mit. Gesetzt wird alles zusammen. */
    private function setBulkShares(SymfonyStyle $io, Player $player): bool
    {
        $planet = $this->choosePlayerPlanet($io, $player);
        if ($planet === null) {
            return true;
        }

        $now = $this->clock->now();
        $io->text([
            sprintf(
                '%s: %d von %d m³ belegt. Die Anteile ergeben zusammen genau 100 %%, Enter behält den Wert.',
                StorageKind::BULK->getLabel(),
                $planet->getStorageVolumeUsed(StorageKind::BULK),
                $planet->getStorageVolumeCapacity(StorageKind::BULK, $now),
            ),
            'Über seinen Anteil wächst ein Bestand nicht. Was schon darüber liegt, bleibt.',
        ]);

        $percents = [];
        foreach ($planet->getBulkShares() as $value => $current) {
            $type = ResourceType::from($value);
            $answer = trim((string) $io->ask(
                sprintf('%s in %% (Bestand %d, noch %d %% frei)', $type->getLabel(), $planet->getResourceAmount($type), 100 - array_sum($percents)),
                (string) $current,
            ));
            $percent = filter_var($answer, FILTER_VALIDATE_INT);
            if ($percent === false) {
                throw InvalidBulkSharesException::forEntry($value, $answer);
            }
            $percents[$value] = $percent;
        }
        $io->text(sprintf('Summe: %d %%', array_sum($percents)));
        $this->lastActionParams = ['planet_id' => (string) $planet->getId(), 'percents' => $percents];

        $this->dispatch(new SetBulkSharesCommand($player->getId(), $planet->getId(), $percents));
        $io->success(sprintf('%s neu verteilt.', StorageKind::BULK->getLabel()));

        return true;
    }

    /** T-357: Bestand eines Planeten verwerfen, um Platz zu schaffen. */
    private function discardStock(SymfonyStyle $io, Player $player): bool
    {
        $planet = $this->choosePlayerPlanet($io, $player);
        if ($planet === null) {
            return true;
        }
        $names = $labels = [];
        foreach ($planet->getResources() as $stock) {
            if ($stock->getAmount() > 0) {
                $names[$stock->getType()->value] = $stock->getType()->getLabel();
                $labels[$stock->getType()->value] = sprintf('%s (%d)', $stock->getType()->getLabel(), $stock->getAmount());
            }
        }
        if ($labels === []) {
            $io->note('Hier liegt kein Bestand.');

            return true;
        }

        $resource = ResourceType::from($this->pick($io, 'Rohstoff', $labels, $names));
        $amount = (int) filter_var($this->askAmount($io, 'Menge', '0'), FILTER_VALIDATE_INT);
        $this->lastActionParams = ['planet_id' => (string) $planet->getId(), 'resources' => [$resource->value => $amount]];
        // Vor der Rückfrage: was abgelehnt wird, muss man nicht erst bestätigen.
        $this->discardStockService->check($player->getId(), $planet->getId(), $resource, $amount);
        if (!$this->confirm($io, sprintf('%d %s unwiderruflich abwerfen?', $amount, $resource->getLabel()), false)) {
            $this->lastActionParams['confirmed'] = false;
            $io->note('Nichts abgeworfen.');

            return true;
        }
        $this->dispatch(new DiscardStockCommand($player->getId(), $planet->getId(), $resource, $amount));
        $io->success(sprintf('%d %s abgeworfen.', $amount, $resource->getLabel()));

        return true;
    }

    private function cancelBuild(SymfonyStyle $io, Player $player): bool
    {
        $planet = $this->choosePlayerPlanet($io, $player);
        if ($planet === null) {
            return true;
        }

        $now = $this->clock->now();
        $unfinished = [];
        foreach ($planet->getBuildings() as $b) {
            if (!$b->isReady($now)) {
                $unfinished[] = $b;
            }
        }
        if ($unfinished === []) {
            $io->note('Keine laufenden Bauten/Ausbauten auf diesem Planeten.');

            return true;
        }

        $choices = [];
        $byId = [];
        foreach ($unfinished as $b) {
            $kind = $b->getLevel() === 1 ? 'Neubau' : sprintf('Ausbau Stufe %d→%d', $b->getLevel() - 1, $b->getLevel());
            $choices[(string) $b->getId()] = sprintf('%s %s%s', $b->getType()->getLabel(), $kind, ObjectLabel::buildingMarks($b));
            $byId[(string) $b->getId()] = $b;
        }
        $building = $byId[$this->pick($io, 'Bau zum Abbrechen', $choices)];

        $this->lastActionParams = [
            'planet_id' => (string) $planet->getId(),
            'building_id' => (string) $building->getId(),
            'building_type' => $building->getType()->value,
            'level_at_cancel' => $building->getLevel(),
        ];
        $label = ObjectLabel::building($building);
        $this->dispatch(new \App\Building\Command\CancelBuildCommand($planet->getId(), $building->getId()));
        $io->success(sprintf('Auftrag abgebrochen: %s. 50 %% der Rohstoffe und die Bevölkerung sind zurück, wartende Ausbauten des Gebäudes sind entfernt und voll erstattet.', $label));

        return true;
    }

    /** T-365 */
    private function removeBuildOrder(SymfonyStyle $io, Player $player): bool
    {
        $planet = $this->choosePlayerPlanet($io, $player);
        if ($planet === null) {
            return true;
        }

        $orders = [];
        foreach ($this->statusService->getStatus($player->getId())->planets as $status) {
            if ($status->id === (string) $planet->getId()) {
                $orders = $status->buildQueue;
            }
        }
        if ($orders === []) {
            $io->note('Auf diesem Planeten wartet kein Bauauftrag.');

            return true;
        }

        $choices = [];
        foreach ($orders as $i => $order) {
            $choices[$i + 1] = $order->getLabel();
        }
        $order = $orders[(int) $this->pick($io, 'Bauauftrag entfernen', $choices) - 1];

        $this->lastActionParams = [
            'planet_id' => (string) $planet->getId(),
            'order_id' => $order->id,
            'job' => $order->job->value,
            'building_type' => $order->type->value,
        ];
        $this->dispatch(new \App\Building\Command\RemoveBuildOrderCommand($planet->getId(), new BuildingId($order->id)));
        $io->success(sprintf('Auftrag entfernt: %s. Alle Rohstoffe sind zurück, spätere Ausbauten des Gebäudes sind mit entfernt.', $order->getLabel()));

        return true;
    }

    private function demolishBuilding(SymfonyStyle $io, Player $player): bool
    {
        $planet = $this->choosePlayerPlanet($io, $player);
        if ($planet === null) {
            return true;
        }

        $buildings = $planet->getBuildings()->toArray();
        if ($buildings === []) {
            $io->note('Auf diesem Planeten stehen keine Gebäude.');

            return true;
        }

        $choices = [];
        $byId = [];
        foreach ($buildings as $b) {
            $choices[(string) $b->getId()] = ObjectLabel::building($b);
            $byId[(string) $b->getId()] = $b;
        }
        $building = $byId[$this->pick($io, 'Gebäude zum Abreißen', $choices)];

        $this->lastActionParams = [
            'planet_id' => (string) $planet->getId(),
            'building_id' => (string) $building->getId(),
            'building_type' => $building->getType()->value,
            'level' => $building->getLevel(),
        ];
        $label = ObjectLabel::building($building);
        $building = $this->dispatch(new \App\Building\Command\DemolishBuildingCommand($planet->getId(), $building->getId()));
        if ($building instanceof BuildOrder) {
            $io->success(sprintf('Abriss eingereiht: %s', $label));

            return true;
        }
        $io->success(sprintf(
            'Abriss gestartet: %s, fertig %s',
            $label,
            $building->getDemolishAt()?->format('H:i:s') ?? '—',
        ));

        return true;
    }

    /** T-361: Zur Wahl steht nur, was beschädigt ist. */
    /** T-392: `[Hülle 500/1000]`, in der Werft mit Restzeit. */
    private function hullLabel(\App\Ship\Model\Ship $ship): string
    {
        $now = $this->clock->now();
        $max = $this->hulls->hullOf($ship);

        return sprintf(
            '[Hülle %d/%d%s]',
            min($max, $ship->getHullDamagedTo($now) ?? $max),
            $max,
            $ship->isUnderRepair($now) ? ', in Reparatur noch ' . DurationLabel::until($ship->getRepairFinishedAt(), $now) : '',
        );
    }

    private function repairShip(SymfonyStyle $io, Player $player): bool
    {
        $ships = [];
        foreach ($this->shipRepository->findOwnedBy($player) as $ship) {
            $hp = $ship->getHullDamagedTo($this->clock->now());
            if ($hp !== null && $hp < $this->hulls->hullOf($ship)) {
                $ships[(string) $ship->getId()] = $ship;
            }
        }
        if ($ships === []) {
            $io->note('Kein Schiff ist beschädigt.');

            return true;
        }

        $choices = [];
        foreach ($ships as $id => $ship) {
            $cost = $this->shipRepairs->getCost($ship);
            $parts = [];
            foreach ($cost->resources as $resource => $amount) {
                $parts[] = sprintf('%d %s', $amount, ResourceType::from($resource)->getLabel());
            }
            $planet = $ship->getPlanet();
            $choices[$id] = sprintf(
                '%s%s %s — %s, %s',
                ObjectLabel::ship($ship),
                $planet === null ? '' : ' auf ' . $this->planetLabel($planet),
                $this->hullLabel($ship),
                implode(', ', $parts),
                DurationLabel::fromSeconds($cost->seconds),
            ) . ($planet === null ? '' : $this->storageMarker([$planet], $cost->resources));
        }
        $ship = $ships[$this->pick($io, 'Schiff zum Reparieren', $choices)];

        $this->lastActionParams = ['ship_id' => (string) $ship->getId()];
        $planet = $ship->getPlanet();
        if ($planet !== null) {
            $this->attemptedCost = [[$planet], $this->shipRepairs->getCost($ship)->resources];
        }
        $ship = $this->dispatch(new RepairShipCommand($ship->getId()));
        $io->success(sprintf('Reparatur gestartet: %s, fertig in %s.', ObjectLabel::ship($ship), DurationLabel::until($ship->getRepairFinishedAt(), $this->clock->now())));

        return true;
    }

    private function repairBuilding(SymfonyStyle $io, Player $player): bool
    {
        $planet = $this->choosePlayerPlanet($io, $player);
        if ($planet === null) {
            return true;
        }

        $buildings = array_values(array_filter(
            $planet->getBuildings()->toArray(),
            static fn (Building $b): bool => $b->getOverallCondition() < 100,
        ));
        if ($buildings === []) {
            $io->note('Auf diesem Planeten ist kein Gebäude beschädigt.');

            return true;
        }

        $choices = [];
        $byId = [];
        foreach ($buildings as $b) {
            $byId[(string) $b->getId()] = $b;
            $cost = $this->repairService->getCost($b);
            $parts = [];
            foreach ($cost->iterateResources() as [$type, $amount]) {
                $parts[] = sprintf('%d %s', $amount, $type->getLabel());
            }
            $choices[(string) $b->getId()] = sprintf(
                '%s, Zustand %d %% — %s',
                ObjectLabel::building($b),
                $b->getOverallCondition(),
                $parts === [] ? 'kostenlos' : implode(', ', $parts),
            ) . $this->storageMarker([$planet], $cost->resources);
        }
        $building = $byId[$this->pick($io, 'Gebäude zum Reparieren', $choices)];

        $this->lastActionParams = [
            'planet_id' => (string) $planet->getId(),
            'building_id' => (string) $building->getId(),
            'building_type' => $building->getType()->value,
            'level' => $building->getLevel(),
            'condition' => $building->getOverallCondition(),
        ];
        $this->attemptedCost = [[$planet], $this->repairService->getCost($building)->resources];
        $label = ObjectLabel::building($building);
        $this->dispatch(new \App\Building\Command\RepairBuildingCommand($planet->getId(), $building->getId()));
        $io->success(sprintf('Repariert: %s, Zustand wieder 100 %%.', $label));

        return true;
    }

    private function upgradeBuilding(SymfonyStyle $io, Player $player): bool
    {
        $planet = $this->choosePlayerPlanet($io, $player);
        if ($planet === null) {
            return true;
        }

        // T-331: Was seine höchste Stufe hat, steht nicht zur Wahl. Was noch zu ihr ausgebaut wird, schon (T-383).
        $now = $this->clock->now();
        $byId = [];
        $choices = [];
        foreach ($planet->getBuildings() as $b) {
            if ($b->getType()->isMaxLevel($b->getLevel()) && $b->isReady($now)) {
                continue;
            }
            $byId[(string) $b->getId()] = $b;
            $choices[(string) $b->getId()] = $this->upgradeLabel($planet, $b, $now);
        }
        if ($byId === []) {
            $io->note('Auf diesem Planeten lässt sich nichts ausbauen.');

            return true;
        }
        $building = $byId[$this->pick($io, 'Gebäude zum Ausbauen', $choices)];

        $this->lastActionParams = [
            'planet_id' => (string) $planet->getId(),
            'building_id' => (string) $building->getId(),
            'building_type' => $building->getType()->value,
            'from_level' => $level = $this->upgradeService->plannedLevel($planet, $building),
        ];
        $storageKind = $this->chooseStorageKind($io, $planet, $building->getType());
        $this->attemptedCost = [[$planet], $this->buildingResourceCost($building->getType(), $level)];
        $label = sprintf('%s Stufe %d%s', $building->getType()->getLabel(), $level + 1, ObjectLabel::buildingMarks($building));
        $result = $this->dispatch(new UpgradeBuildingCommand($planet->getId(), $building->getId(), $storageKind));
        $io->success(sprintf('%s: %s', $result instanceof BuildOrder ? 'Ausbau eingereiht' : 'Ausbau gestartet', $label));

        return true;
    }

    /** T-383: Wie beim Neubau: Zielstufe, Kosten, Bauzeit und Sperrgrund. Laufende und wartende Ausbauten zählen zur Stufe (T-365). */
    private function upgradeLabel(Planet $planet, Building $building, \DateTimeImmutable $now): string
    {
        $type = $building->getType();
        $level = $this->upgradeService->plannedLevel($planet, $building);
        if ($type->isMaxLevel($level)) {
            // Die höchste Stufe entsteht gerade oder wartet schon.
            return sprintf('%s → Stufe %d%s, %s', $type->getLabel(), $level, ObjectLabel::buildingMarks($building), $level > $building->getLevel() ? 'eingereiht' : 'im Bau');
        }
        $cost = $this->buildingCostConfig->getCost($type, currentLevel: $level);
        $parts = [];
        foreach ($cost->resources as $resource => $amount) {
            $parts[] = sprintf('%d %s', $amount, ResourceType::from($resource)->getLabel());
        }
        $parts[] = sprintf('%d Bevölkerung', $cost->populationCost);
        $parts[] = DurationLabel::fromSeconds($this->upgradeService->getDurationSeconds($planet, $building, $now));
        $label = sprintf('%s → Stufe %d%s (%s)', $type->getLabel(), $level + 1, ObjectLabel::buildingMarks($building), implode(', ', $parts));
        if (!$building->isReady($now)) {
            $label .= ', noch im Bau';
        }

        $blocker = $this->upgradeService->findBlocker($planet, $building, $now);
        if ($blocker !== null) {
            $label = sprintf('🔒 %s — %s', $label, $this->refusals->for($blocker));
        }

        return $label . $this->storageMarker([$planet], $cost->resources);
    }

    private function buildShip(SymfonyStyle $io, Player $player): bool
    {
        $planet = $this->choosePlayerPlanet($io, $player);
        if ($planet === null) {
            return true;
        }

        if (!$planet->hasShipyard($this->clock->now())) {
            $io->warning($this->refusals->for(new MissingShipyardException($planet->getId())));

            return true;
        }

        $choices = [];
        foreach (ShipType::cases() as $st) {
            $resources = $this->shipCostConfig->getResourceCost($st);
            $costParts = [];
            foreach ($resources as $rType => $amount) {
                $costParts[] = sprintf('%d %s', $amount, ResourceType::from($rType)->getLabel());
            }
            $costParts[] = sprintf('%d Bevölkerung', $this->shipCostConfig->getPopulationCost($st));
            $costParts[] = sprintf('%d min', (int) round($this->shipCostConfig->getDurationSeconds($st) / 60));
            $choices[$st->value] = sprintf('%s (%s, Fracht %d m³)', $st->getLabel(), implode(', ', $costParts), $this->stargateBonuses->cargoVolume($player, $st))
                . $this->storageMarker([$planet], $resources);
        }
        foreach ($this->shipOptions->forPlanet($planet) as $option) {
            if (!$option->type instanceof ShipClass) {
                continue;
            }
            $costs = array_map(static fn (array $item): string => sprintf('%d %s', $item['amount'], $item['resource']->getLabel()), $option->resources);
            $label = sprintf(
                '%s (%s, %d Bevölkerung, 1 freier Captain, %s, Fracht %d m³)',
                $option->type->getLabel(),
                implode(', ', $costs),
                $option->population,
                $option->getDurationLabel(),
                $option->cargoVolume,
            );
            // T-398: Der Grund steht schon vor der Wahl dabei, wie im Web.
            if ($option->blocker !== null) {
                $label = sprintf('🔒 %s — %s', $label, $option->blocker);
            }
            $choices[$option->type->value] = $label . $this->storageMarker([$planet], $this->shipOptions->costOf($option->type));
        }
        $enumValue = $this->pick($io, 'Schiffstyp', $choices, $this->names([...ShipType::cases(), ...ShipClass::cases()]));
        $this->lastActionParams = [
            'planet_id' => (string) $planet->getId(),
            'ship_type' => (string) $enumValue,
        ];
        $type = ShipType::tryFrom($enumValue) ?? ShipClass::from($enumValue);
        $this->attemptedCost = [[$planet], $this->shipOptions->costOf($type)];
        $ship = $this->dispatch($type instanceof ShipClass
            ? new BuildShipCommand($planet->getId(), shipClass: $type)
            : new BuildShipCommand($planet->getId(), $type));
        $io->success(sprintf('Bau gestartet: %s, fertig %s', ObjectLabel::ship($ship), $ship->getFinishedAt()?->format('H:i:s') ?? '—'));

        return true;
    }

    private function buildProbe(SymfonyStyle $io, Player $player): bool
    {
        $planet = $this->choosePlayerPlanet($io, $player);
        if ($planet === null) {
            return true;
        }

        if (!$planet->hasProbeLab($this->clock->now())) {
            $io->warning($this->refusals->for(new MissingProbeLabException($planet->getId())));

            return true;
        }

        $choices = [];
        $types = array_values(array_filter(ProbeType::cases(), static fn (ProbeType $type): bool => $type->isAvailable()));
        foreach ($types as $pt) {
            $resources = $this->probeCostConfig->getResourceCost($pt);
            $costParts = [];
            foreach ($resources as $rType => $amount) {
                $costParts[] = sprintf('%d %s', $amount, ResourceType::from($rType)->getLabel());
            }
            $costParts[] = sprintf('%d min', (int) round($this->probeCostConfig->getDurationSeconds($pt) / 60));
            $choices[$pt->value] = sprintf('%s (%s)', $pt->getLabel(), implode(', ', $costParts))
                . $this->storageMarker([$planet], $resources);
        }
        $enumValue = $this->pick($io, 'Sondentyp', $choices, $this->names($types));
        $this->lastActionParams = [
            'planet_id' => (string) $planet->getId(),
            'probe_type' => (string) $enumValue,
        ];
        $this->attemptedCost = [[$planet], $this->probeCostConfig->getResourceCost(ProbeType::from((string) $enumValue))];
        $probe = $this->dispatch(new BuildProbeCommand($planet->getId(), ProbeType::from((string) $enumValue)));
        $io->success(sprintf('Bau gestartet: %s', ObjectLabel::probe($probe)));

        return true;
    }

    /** T-363 */
    private function launchProbe(SymfonyStyle $io, Player $player): bool
    {
        $ready = $this->probeOverview->readyProbes($player);
        if ($ready === []) {
            $io->note('Keine fertige Systemsonde. Sonden baust du im Sondenlabor (Sonde bauen).');

            return true;
        }
        $targets = [];
        foreach ($this->unexploredSystems($player) as $id => $system) {
            if ($this->probeRepository->findUnderwayTo($player, $system) === null) {
                $targets[$id] = $system;
            }
        }
        if ($targets === []) {
            $io->note('Kein entdecktes System wartet auf eine Sonde. Ein Teleskop deckt weitere auf.');

            return true;
        }

        $choices = [];
        foreach ($targets as $id => $system) {
            $choices[$id] = $system->getName() . $this->distanceLabel($player, $system);
        }
        $systemId = $this->pick($io, 'Ziel', $choices);
        $probeId = $this->pick($io, 'Sonde', $this->probeOverview->launchChoices($ready, $targets[$systemId]));
        $this->lastActionParams = ['probe_id' => $probeId, 'system_id' => $systemId];
        $probe = $this->dispatch(new LaunchProbeCommand($player->getId(), new ProbeId($probeId), new SolarSystemId($systemId)));
        $io->success(sprintf(
            '%s fliegt nach %s — Ankunft %s',
            ObjectLabel::probe($probe),
            $probe->getTargetSystem()->getName(),
            $probe->getArrivesAt()->format('Y-m-d H:i:s'),
        ));

        return true;
    }

    /** @return array<string, SolarSystem> T-363: entdeckt, aber noch nicht erkundet, System-ID => System */
    private function unexploredSystems(Player $player): array
    {
        $systems = [];
        foreach ($this->discoveryRepository->findByPlayer($player) as $discovery) {
            $systems[(string) $discovery->getSolarSystem()->getId()] = $discovery->getSolarSystem();
        }

        return array_diff_key($systems, $this->exploration->exploredSystems($player));
    }

    /** T-363 */
    private function probeLabel(Probe $probe): string
    {
        return ObjectLabel::probe($probe) . match (true) {
            $probe->isLaunched() => sprintf(' ist unterwegs nach %s, Ankunft %s', $probe->getTargetSystem()->getName(), $probe->getArrivesAt()->format('Y-m-d H:i:s')),
            $probe->isReady($this->clock->now()) => ' ist startbereit',
            default => sprintf(' ist im Bau, fertig %s', $probe->getFinishedAt()->format('Y-m-d H:i:s')),
        };
    }

    private function createFleet(SymfonyStyle $io, Player $player): bool
    {
        // Sammeln aller eligible Ships (ready, kein Fleet, gleicher Planet)
        $ships = [];
        foreach ($player->getPlanets() as $planet) {
            foreach ($this->shipRepository->findByPlanet($planet) as $ship) {
                if ($ship->getFleet() === null && $ship->isReady($this->clock->now()) && !$ship->isUnderRepair($this->clock->now())) {
                    $ships[] = $ship;
                }
            }
        }
        if ($ships === []) {
            $io->note('Keine freien Schiffe (fertig und in keiner Flotte).');

            return true;
        }

        $choices = [];
        foreach ($ships as $s) {
            $choices[$s->getId()->__toString()] = sprintf('%s auf %s', ObjectLabel::ship($s), $this->planetLabel($s->getPlanet()));
        }
        $selected = $this->pick($io, 'Schiff für die neue Flotte', $choices);
        // Symfony-Choice gibt einen einzelnen Wert. Wir wrap to array für Multi-Ship-Fleet.
        $shipIds = [new \App\Ship\ValueObject\ShipId($selected)];

        $fleet = $this->dispatch(new CreateFleetCommand($player->getId(), $shipIds));
        $this->lastActionParams = [
            'fleet_id' => (string) $fleet->getId(),
            'ship_ids' => array_map(fn ($id) => (string) $id, $shipIds),
            'origin_planet_id' => (string) $fleet->getOriginPlanet()?->getId(),
        ];
        $io->success(sprintf('%s gebildet auf %s', ObjectLabel::fleet($fleet), $this->planetLabel($fleet->getOriginPlanet())));

        return true;
    }

    private function moveFleet(SymfonyStyle $io, Player $player): bool
    {
        $fleet = $this->chooseDockedFleet($io, $player);
        if ($fleet === null) {
            return true;
        }

        // T-363: Nur was der Spieler kennt.
        $explored = $this->exploration->exploredSystems($player);
        $choices = [];
        foreach ($this->planetRepository->findAll() as $p) {
            $sys = $p->getSolarSystem();
            if ($sys !== null && !isset($explored[(string) $sys->getId()])) {
                continue;
            }
            $choices[$p->getId()->__toString()] = $this->planetLabel($p);
        }
        // T-333: Halt am Rand eines Systems, von dort geht es weiter.
        $systems = [];
        foreach ($explored as $system) {
            $systems[(string) $system->getId()] = $system->getId();
            $choices[(string) $system->getId()] = sprintf('Rand von %s (dort kein Tanken)', $system->getName());
        }
        $targetId = $this->pick($io, 'Ziel', $choices);
        $target = $systems[$targetId] ?? new \App\Planet\ValueObject\PlanetId($targetId);
        $this->lastActionParams = [
            'fleet_id' => (string) $fleet->getId(),
            isset($systems[$targetId]) ? 'target_rim_id' : 'target_planet_id' => $targetId,
        ];
        // T-307: Stopps, Dauer und Verbrauch vor dem Start. Wirft dieselben Ablehnungen wie der Start.
        [$chosen, $chosenStops] = $this->chooseRoute($io, $player, $this->movement->suggestions($fleet->getId(), $target));
        $stops = $chosen->stops();
        // T-306: sonst nur Flug, Rückweg und Bergung
        $fullTank = $this->confirm($io, 'Tanks ganz füllen (für weitere Ziele ohne eigenen Planeten dazwischen)?', false);
        $this->lastActionParams['full_tank'] = $fullTank;
        if ($stops !== [] && !$this->confirm($io, 'Flug über die Zwischenstopps starten?', true)) {
            return true;
        }
        $fleet = $this->dispatch(new MoveFleetCommand($fleet->getId(), $target, $fullTank, $chosenStops));
        $io->success(sprintf(
            '%s ist unterwegs — %s %s',
            ObjectLabel::fleet($fleet),
            $stops === [] ? 'Ankunft' : 'erster Zwischenstopp erreicht',
            $fleet->getArrivedAt()?->format('Y-m-d H:i:s'),
        ));

        return true;
    }

    /**
     * T-332: Zeigt die Routen und fragt, wenn es mehr als eine gibt.
     *
     * @param non-empty-list<FlightRoute> $routes die schnellste zuerst
     *
     * @return array{FlightRoute, list<\App\Planet\ValueObject\PlanetId>|null} Route und Stopps für das Command, NULL ohne Wahl
     */
    private function chooseRoute(SymfonyStyle $io, Player $player, array $routes): array
    {
        $choices = [];
        $byName = [];
        foreach ($routes as $route) {
            $names = implode(', ', array_map(static fn (RouteName $name): string => $name->getLabel(), $route->names));
            if (count($routes) > 1) {
                $io->text(sprintf('<info>Route: %s</info>', $names));
            }
            $this->showRoute($io, $player, $route);
            $key = $route->names[0]->value;
            $byName[$key] = $route;
            $choices[$key] = sprintf(
                '%s — %s, %s',
                $names,
                $this->durationLabel($route->seconds()),
                $route->stops() === [] ? 'ohne Zwischenstopp' : sprintf(count($route->stops()) === 1 ? '%d Zwischenstopp' : '%d Zwischenstopps', count($route->stops())),
            );
        }
        if (count($routes) === 1) {
            return [$routes[0], null];
        }

        $routeNames = [];
        foreach ($byName as $key => $candidate) {
            $routeNames[$key] = $candidate->names[0]->getLabel();
        }
        $route = $byName[$this->pick($io, 'Route', $choices, $routeNames, RouteName::FASTEST->value)];
        $stops = array_map(static fn (Planet $stop): \App\Planet\ValueObject\PlanetId => $stop->getId(), $route->stops());
        $this->lastActionParams['stops'] = $route->stopIds();

        return [$route, $stops];
    }

    private function showRoute(SymfonyStyle $io, Player $player, FlightRoute $route): void
    {
        $stops = $route->stops();
        $io->text(sprintf(
            'Flug: %s, %s, Verbrauch je Schiff je %d Wasser, Nahrung und Sauerstoff.',
            $this->durationLabel($route->seconds()),
            self::ticks($route->ticks()),
            $route->supplies(),
        ) . $this->cargoLabel(' Aus der Fracht der Transporter für die ganze Flotte', $route->cargoUse)
            . $this->cargoLabel(' Für den Rückweg bleibt in der Fracht', $route->cargoHome));
        foreach ($route->segments() as $segment) {
            $io->text('  ' . $this->segmentLabel($player, $segment));
        }
        if ($stops === []) {
            return;
        }
        $io->text(sprintf('Zwischenstopps (%d): %s', count($stops), $this->planetList($stops)));
        foreach ($route->refuels as $refuel) {
            $io->text(sprintf(
                '  %s tankt die Flotte%s%s',
                $this->planetLabel($refuel->planet),
                $this->cargoLabel('', $refuel->amounts),
                $refuel->isShort() ? ' Der Vorrat dort reicht heute nicht: Die Flotte wartet, bis er da ist.' : '',
            ));
        }
    }

    /** T-307 */
    private function abortFlight(SymfonyStyle $io, Player $player): bool
    {
        $choices = [];
        foreach ($this->fleetRepository->findAll() as $fleet) {
            if ($fleet->getPlayer()->getId()->equals($player->getId())
                && (($fleet->getRouteDestination() !== null && $fleet->getColonyFlight() === null) || $this->routes->canLeaveRim($fleet, $this->clock->now()))
            ) {
                $choices[(string) $fleet->getId()] = $fleet->isAtRim()
                    ? sprintf('%s (am %s, fliegt zum nächsten eigenen Planeten)', ObjectLabel::fleet($fleet), $this->choicePlace($fleet->getOrigin()))
                    : sprintf('%s (Ziel %s)', ObjectLabel::fleet($fleet), $this->choicePlace($fleet->getDestination()));
            }
        }
        if ($choices === []) {
            $io->note('Kein Flug mit Zwischenstopps oder an einem Rand zum Abbrechen (Kolonieschiffe: Kolonieflug abbrechen).');

            return true;
        }

        $fleetId = $this->pick($io, 'Flug', $choices);
        $this->lastActionParams = ['fleet_id' => $fleetId];
        $fleet = $this->dispatch(new AbortFlightCommand($player->getId(), new \App\Fleet\ValueObject\FleetId($fleetId)));
        $io->success($fleet->isDocked()
            ? sprintf('Flug abgebrochen — die Flotte bleibt auf %s.', $this->planetLabel($fleet->getOriginPlanet()))
            : sprintf('Flug abgebrochen — die Flotte erreicht %s am %s.', $this->choicePlace($fleet->getTarget()), $fleet->getArrivedAt()?->format('Y-m-d H:i:s')));

        return true;
    }

    /**
     * T-328
     *
     * @param array<string, int> $amounts ResourceType-Wert => Menge
     */
    private function cargoLabel(string $label, array $amounts): string
    {
        $parts = [];
        foreach ($amounts as $resource => $amount) {
            $parts[] = sprintf('%d %s', $amount, ResourceType::from($resource)->getLabel());
        }

        return $parts === [] ? '' : sprintf('%s: %s.', $label, implode(', ', $parts));
    }

    /** T-383, T-391: Ort ohne UUID. */
    private function choicePlace(Planet|SolarSystem|null $place): string
    {
        return $place instanceof SolarSystem ? ObjectLabel::place($place) : $this->planetLabel($place);
    }

    /** T-391: Zum Status-Eintrag der Planet, für dessen Bezeichnung. */
    private function planetOf(Player $player, string $planetId): ?Planet
    {
        foreach ($this->playerRepository->find($player->getId())?->getPlanets() ?? [] as $planet) {
            if ((string) $planet->getId() === $planetId) {
                return $planet;
            }
        }

        return null;
    }

    private function planetLabel(?Planet $planet): string
    {
        return $planet === null ? '?' : ObjectLabel::planetChoice($planet);
    }

    /** T-333 */
    private function segmentLabel(Player $player, FlightSegment $segment): string
    {
        return sprintf(
            '%s: %s, je %d Wasser, Nahrung und Sauerstoff',
            $this->fleetOverview->segmentView($player, $segment)->label,
            $this->durationLabel($segment->seconds),
            $segment->supplies(),
        );
    }

    private function durationLabel(int $seconds): string
    {
        return sprintf('%d h %02d min', intdiv($seconds, 3600), intdiv($seconds % 3600, 60));
    }

    /** @param list<\App\Planet\Model\Planet> $planets */
    private function planetList(array $planets): string
    {
        return implode('; ', array_map($this->planetLabel(...), $planets));
    }

    /** T-366: Vorwarnung vor dem Notheimflug. */
    private function emergencyWarning(SymfonyStyle $io, \App\Fleet\Model\Fleet $fleet, \DateTimeImmutable $now): void
    {
        $seconds = $this->strandedFleets->secondsUntilEmergencyFlight($fleet, $now);
        if ($seconds === null) {
            return;
        }
        $io->text(sprintf(
            '    Warnung: Die Flotte sitzt fest. Notheimflug %s, die Fracht an Bord verfällt dabei.',
            $seconds === 0 ? 'beim nächsten Tick' : 'in ' . \App\GameState\ValueObject\DurationLabel::fromSeconds($seconds),
        ));
    }

    /** T-307: Laufende Etappe oder Grund des Wartens. */
    private function routeLabel(\App\Fleet\Model\Fleet $fleet): string
    {
        // T-332
        return $this->legLabel($fleet) . ($fleet->isRouteChanged() ? ' — die gewählte Route ging nicht mehr, die Flotte nahm einen anderen Weg' : '');
    }

    private function legLabel(\App\Fleet\Model\Fleet $fleet): string
    {
        $destination = $fleet->getRouteDestination();
        if ($destination === null) {
            return match (true) {
                $fleet->isAtRim() => sprintf(' — am %s', $this->choicePlace($fleet->getOrigin())),
                $fleet->isInTransit() && $fleet->getTarget() instanceof SolarSystem => sprintf(' — zum %s', $this->choicePlace($fleet->getTarget())),
                default => '',
            };
        }
        if ($fleet->isWaitingAtStopover()) {
            return sprintf(
                ' — wartet auf %s, Ziel %s: %s',
                $this->planetLabel($fleet->getOriginPlanet()),
                $this->choicePlace($destination),
                $this->refusal($this->routes->waitingCause($fleet)) ?? 'fliegt mit dem nächsten Tick weiter',
            );
        }

        return sprintf(
            ' — Etappe %d/%d bis %s, Ziel %s',
            $fleet->getRouteLeg(),
            $fleet->getRouteLegs(),
            $this->choicePlace($fleet->getTarget()),
            $this->choicePlace($destination),
        );
    }

    private function disbandFleet(SymfonyStyle $io, Player $player): bool
    {
        $fleet = $this->chooseDockedFleet($io, $player);
        if ($fleet === null) {
            return true;
        }
        $this->lastActionParams = ['fleet_id' => (string) $fleet->getId()];
        $this->dispatch(new DisbandFleetCommand($fleet->getId()));
        $io->success('Flotte aufgelöst.');

        return true;
    }

    private function loadCargo(SymfonyStyle $io, Player $player): bool
    {
        $ship = $this->chooseTransportShip($io, $player);
        if ($ship === null) {
            return true;
        }
        $resourceVal = $this->pickResource($io, 'Rohstoff', ResourceType::cases());
        $amount = (int) $this->askAmount($io, 'Menge', '100');
        if ($amount < 1) {
            $io->warning('Die Menge muss mindestens 1 sein.');

            return true;
        }
        $this->lastActionParams = [
            'ship_id' => (string) $ship->getId(),
            'resources' => [$resourceVal => $amount],
        ];
        $this->dispatch(new LoadCargoCommand(
            shipId: $ship->getId(),
            resources: [$resourceVal => $amount],
        ));
        $io->success(sprintf('%d %s geladen auf %s', $amount, ResourceType::from($resourceVal)->getLabel(), ObjectLabel::ship($ship)));

        return true;
    }

    private function unloadCargo(SymfonyStyle $io, Player $player): bool
    {
        $ship = $this->chooseTransportShip($io, $player, withSalvage: true);
        if ($ship === null) {
            return true;
        }
        $contents = $ship->getCargo()->getResources();
        if ($contents === []) {
            $io->note('Der Frachtraum ist leer.');

            return true;
        }
        $landing = $ship->getPlanet()?->getCargoLanding($this->clock->now()) ?? new CargoLanding(true);
        if (!$landing->hasSpaceport) {
            $io->text(sprintf('Hier steht kein fertiger Raumhafen: Nur %d%% der Rohstoffe kommen an, Barren, Bauteile und Trümmer bleiben an Bord.', CargoLanding::LANDED_PERCENT));
            foreach ($contents as $value => $onBoard) {
                $type = ResourceType::from($value);
                $io->text(sprintf('  %s: %d an Bord, %s', $type->getLabel(), $onBoard, $landing->accepts($type)
                    ? sprintf('%d würden ankommen', $landing->landed($type, $onBoard))
                    : 'nicht entladbar'));
            }
        }
        $resourceVal = $this->pickResource($io, 'Rohstoff', array_map(ResourceType::from(...), array_keys($contents)));
        $amount = (int) $this->askAmount($io, 'Menge', (string) $contents[$resourceVal]);
        if ($amount < 1) {
            $io->warning('Die Menge muss mindestens 1 sein.');

            return true;
        }
        $this->lastActionParams = [
            'ship_id' => (string) $ship->getId(),
            'resources' => [$resourceVal => $amount],
        ];
        $this->dispatch(new UnloadCargoCommand(
            shipId: $ship->getId(),
            resources: [$resourceVal => $amount],
        ));
        $type = ResourceType::from($resourceVal);
        // T-357: Schüttgut über Anteil oder Platz bleibt an Bord. Neu laden: Die Weltsperre leert den EntityManager.
        $kept = ($this->shipRepository->find($ship->getId()) ?? $ship)->getCargo()->getResource($type) - ($contents[$resourceVal] - $amount);
        $unloaded = $amount - $kept;
        if ($unloaded > 0) {
            $landed = $landing->landed($type, $unloaded);
            $io->success(sprintf('%d %s entladen', $unloaded, $type->getLabel())
                . ($landed === $unloaded ? '' : sprintf(': %d kamen an, %d gingen beim Eintritt verloren (kein Raumhafen)', $landed, $unloaded - $landed)));
        }
        if ($kept > 0) {
            $io->warning(sprintf(
                '%d %s bleiben an Bord: Der Anteil im %s oder das Lager ist voll. Verteile die Anteile neu (Schüttgut aufteilen) oder wirf Bestand ab.',
                $kept,
                $type->getLabel(),
                StorageKind::BULK->getLabel(),
            ));
        }

        return true;
    }

    /** T-376 */
    private function loadPassengers(SymfonyStyle $io, Player $player): bool
    {
        $ship = $this->choosePassengerShip($io, $player, false);
        if ($ship === null) {
            return true;
        }
        $free = $ship->getPlanet()?->getPopulation()->getFree() ?? 0;
        $room = (int) ($ship->getCargoVolumeFree() / ResourceVolumeConfig::getPopMulti());
        $io->text(sprintf('Freie Einwohner: %d, Platz an Bord für %d.', $free, $room));
        $amount = (int) $this->askAmount($io, 'Anzahl', (string) max(1, min($free, $room)));
        if ($amount < 1) {
            $io->warning('Die Menge muss mindestens 1 sein.');

            return true;
        }
        $this->lastActionParams = ['ship_id' => (string) $ship->getId(), 'population' => $amount];
        $this->dispatch(new LoadCargoCommand(shipId: $ship->getId(), popCount: $amount));
        $io->success(sprintf('%d Einwohner geladen auf %s', $amount, ObjectLabel::ship($ship)));

        return true;
    }

    /** T-376 */
    private function unloadPassengers(SymfonyStyle $io, Player $player): bool
    {
        $ship = $this->choosePassengerShip($io, $player, true);
        if ($ship === null) {
            return true;
        }
        $onBoard = $ship->getCargo()->getPopCount();
        $ruin = $ship->getPlanet()?->isRuin() === true;
        $amount = (int) $this->askAmount($io, 'Anzahl', (string) $onBoard);
        if ($amount < 1) {
            $io->warning('Die Menge muss mindestens 1 sein.');

            return true;
        }
        $this->lastActionParams = ['ship_id' => (string) $ship->getId(), 'population' => $amount];
        $this->dispatch(new UnloadCargoCommand(shipId: $ship->getId(), popCount: $amount));
        // Neu laden: Die Weltsperre leert den EntityManager.
        $left = $onBoard - ($this->shipRepository->find($ship->getId()) ?? $ship)->getCargo()->getPopCount();
        $io->success(sprintf('%d Einwohner ausgestiegen', $left) . ($ruin ? ', die Ruine ist wieder besiedelt' : ''));
        if ($left < $amount) {
            $io->warning(sprintf('%d bleiben an Bord: Es fehlt Wohnraum.', $amount - $left));
        }

        return true;
    }

    /** Fertige Transporter und Kolonieschiffe: zum Einladen am eigenen Planeten, zum Ausladen auch an einer Ruine. */
    private function choosePassengerShip(SymfonyStyle $io, Player $player, bool $unload): ?\App\Ship\Model\Ship
    {
        $ships = [];
        $choices = [];
        foreach ($this->shipRepository->findOwnedBy($player) as $ship) {
            $planet = $ship->getPlanet();
            if (
                $planet === null
                || !$ship->isReady($this->clock->now())
                || !($ship->getType()->isTransport() || $ship->getType() === ShipType::COLONY_SHIP)
                || !($planet->isOwnedBy($player) || ($unload && $planet->isRuin()))
                || ($unload && $ship->getCargo()->getPopCount() === 0)
            ) {
                continue;
            }
            $id = (string) $ship->getId();
            $ships[$id] = $ship;
            $choices[$id] = sprintf('%s auf %s%s (an Bord %d Einwohner)', ObjectLabel::ship($ship), $this->planetLabel($planet), $planet->isRuin() ? ' (Ruine)' : '', $ship->getCargo()->getPopCount());
        }
        if ($ships === []) {
            $io->note($unload ? 'Kein Schiff hat Passagiere an Bord, das hier aussteigen lassen kann.' : 'Kein fertiger Transporter oder Kolonieschiff an einem eigenen Planeten.');

            return null;
        }

        return $ships[$this->pick($io, 'Schiff', $choices)];
    }

    /** T-350: Fracht ins All, auch im Flug. */
    private function jettisonCargo(SymfonyStyle $io, Player $player): bool
    {
        $ships = [];
        $choices = [];
        foreach ($this->shipRepository->findOwnedBy($player) as $ship) {
            if (FleetSupplies::cargoAt($ship, $this->clock->now())->getResources() !== []) {
                $ships[(string) $ship->getId()] = $ship;
                $choices[(string) $ship->getId()] = sprintf('%s auf %s', ObjectLabel::ship($ship), $this->planetLabel($ship->getPlanet()));
            }
        }
        if ($ships === []) {
            $io->note('Kein Schiff hat Fracht an Bord.');

            return true;
        }
        $ship = $ships[$this->pick($io, 'Schiff', $choices)];
        $onBoard = FleetSupplies::cargoAt($ship, $this->clock->now())->getResources();
        $allowed = $this->jettisonCargoService->jettisonable($ship);
        foreach ($onBoard as $value => $amount) {
            $io->text(sprintf('  %s: %d an Bord, %d abwerfbar', ResourceType::from($value)->getLabel(), $amount, $allowed[$value] ?? 0));
        }
        $resource = ResourceType::from($this->pickResource($io, 'Rohstoff', array_map(ResourceType::from(...), array_keys($onBoard))));
        $amount = (int) filter_var($this->askAmount($io, 'Menge', (string) ($allowed[$resource->value] ?? 0)), FILTER_VALIDATE_INT);
        $this->lastActionParams = ['ship_id' => (string) $ship->getId(), 'resources' => [$resource->value => $amount]];
        // Vor der Rückfrage: was abgelehnt wird, muss man nicht erst bestätigen.
        $this->jettisonCargoService->check($player->getId(), $ship->getId(), $resource, $amount);
        if (!$this->confirm($io, sprintf('%d %s unwiderruflich ins All abwerfen?', $amount, $resource->getLabel()), false)) {
            $this->lastActionParams['confirmed'] = false;
            $io->note('Nichts abgeworfen.');

            return true;
        }
        $this->dispatch(new JettisonCargoCommand($player->getId(), $ship->getId(), $resource, $amount));
        $io->success(sprintf('%d %s abgeworfen.', $amount, $resource->getLabel()));

        return true;
    }

    private function startSalvage(SymfonyStyle $io, Player $player): bool
    {
        $salvageShip = $this->chooseSalvageShip($io, $player);
        if ($salvageShip === null) {
            return true;
        }

        // POIs im selben System wie Ship
        $sys = $salvageShip->getPlanet()?->getSolarSystem();
        if ($sys === null) {
            $io->note('Das Schiff liegt an keinem Planeten in einem System.');

            return true;
        }
        $pois = $this->poiRepository->findBySolarSystem($sys);
        $fields = array_filter($pois, fn ($p) => $p instanceof \App\POI\Model\SalvageableField);
        if ($fields === []) {
            $io->note('In diesem System gibt es nichts zu bergen (Asteroiden- oder Trümmerfeld).');

            return true;
        }

        $choices = [];
        foreach ($fields as $f) {
            $choices[$f->getId()->__toString()] = sprintf('%s (Inhalt %s)', ObjectLabel::poi($f), ObjectLabel::contents($f));
        }
        $poiIdStr = $this->pick($io, 'Bergungsziel', $choices);

        /** @var \App\POI\Model\SalvageableField $field */
        $field = $this->poiRepository->find(new \App\POI\ValueObject\PoiId($poiIdStr));
        $resourceChoices = [];
        foreach ($field->getContents() as $resVal => $amount) {
            $resourceChoices[$resVal] = sprintf('%s (%d)', ResourceType::from($resVal)->getLabel(), $amount);
        }
        $resVal = $this->pick($io, 'Rohstoff zum Bergen', $resourceChoices, $this->names(array_map(ResourceType::from(...), array_keys($resourceChoices))));

        $resource = ResourceType::from($resVal);
        $limit = $this->askSalvageLimit($io, $salvageShip, $field, $resource);

        $this->lastActionParams = [
            'ship_id' => (string) $salvageShip->getId(),
            'poi_id' => $poiIdStr,
            'resource_type' => $resVal,
        ] + ($limit === null ? [] : ['limit_amount' => $limit->amount, 'limit_hours' => $limit->hours]);
        $this->dispatch(new StartSalvageCommand(
            shipId: $salvageShip->getId(),
            poiId: new \App\POI\ValueObject\PoiId($poiIdStr),
            resourceType: $resource,
            limit: $limit,
        ));
        $io->success(sprintf('Bergung gestartet — %s birgt %s, %d je Minute', ObjectLabel::ship($salvageShip), $resource->getLabel(), $field->getSalvageRatePerMinute()));

        return true;
    }

    /** T-405: Zeigt die Höchstbelegung und fragt nach einer Grenze. Vorschlag der Menge: was ins Lager passt. */
    private function askSalvageLimit(SymfonyStyle $io, \App\Ship\Model\Ship $ship, \App\POI\Model\SalvageableField $field, ResourceType $resource): ?SalvageLimit
    {
        $preview = $this->salvagePreviews->preview($ship, $field, $resource, null, $this->clock->now());
        // Passt nichts (Laderaum voll), lehnt die Aktion ab: nach keiner Grenze fragen.
        if ($preview?->units === 0) {
            return null;
        }
        $this->showSalvagePreview($io, $preview);
        $type = $this->pick($io, 'Grenze', ['none' => 'Ohne Grenze', 'amount' => 'Menge (Einheiten)', 'hours' => 'Dauer (Stunden Spielzeit)'], default: 'none');
        if ($type === 'none') {
            return null;
        }
        $suggestion = $preview?->suggestion() ?? 0;
        $answer = $type === 'amount'
            ? $this->askAmount($io, 'Höchstens wie viele Einheiten?', (string) max(1, $suggestion > 0 ? $suggestion : (int) $preview?->units))
            : $this->askAmount($io, 'Höchstens wie viele Stunden?', '1');
        $number = ctype_digit($answer) ? (int) $answer : 0;
        $limit = $type === 'amount' ? SalvageLimit::amount($number) : SalvageLimit::hours($number);
        $this->showSalvagePreview($io, $this->salvagePreviews->preview($ship, $field, $resource, $limit, $this->clock->now()));

        return $limit;
    }

    private function showSalvagePreview(SymfonyStyle $io, ?SalvagePreview $preview): void
    {
        if ($preview === null) {
            return;
        }
        $io->writeln($preview->summary());
        if ($preview->warning() !== null) {
            $io->warning($preview->warning());
        }
    }

    private function stopSalvage(SymfonyStyle $io, Player $player): bool
    {
        $salvageShip = $this->chooseSalvageShip($io, $player, requireActive: true);
        if ($salvageShip === null) {
            return true;
        }
        $this->lastActionParams = ['ship_id' => (string) $salvageShip->getId()];
        $this->dispatch(new StopSalvageCommand($salvageShip->getId()));
        $io->success('Bergung beendet.');

        return true;
    }

    /** T-397 */
    private function startShuttle(SymfonyStyle $io, Player $player): bool
    {
        $options = $this->shuttles->options($player);
        if ($options->getBlocker() !== null) {
            $io->note($options->getBlocker());

            return true;
        }
        $shipId = $this->pick($io, 'Bergungsschiff', $options->ships);
        $fieldId = $this->pick($io, 'Bergungsziel', $options->fields);
        $targetId = $this->pick($io, 'Zielplanet', $options->targets);
        $this->lastActionParams = ['ship_id' => $shipId, 'poi_id' => $fieldId, 'planet_id' => $targetId];
        $ship = $this->dispatch(new StartShuttleCommand(
            $player->getId(),
            new \App\Ship\ValueObject\ShipId($shipId),
            new \App\POI\ValueObject\PoiId($fieldId),
            new \App\Planet\ValueObject\PlanetId($targetId),
        ));
        $io->success(sprintf('%s pendelt jetzt und bringt alles nach %s. Es geht mit dem nächsten Tick los.', ObjectLabel::ship($ship), $options->targets[$targetId]));

        return true;
    }

    private function stopShuttle(SymfonyStyle $io, Player $player): bool
    {
        $choices = [];
        foreach ($this->shuttles->running($player) as $shuttle) {
            $choices[$shuttle->shipId] = sprintf('%s %s', $shuttle->ship, $shuttle->describe());
        }
        if ($choices === []) {
            $io->note('Kein Schiff pendelt gerade.');

            return true;
        }
        $shipId = $this->pick($io, 'Bergungsschiff', $choices);
        $this->lastActionParams = ['ship_id' => $shipId];
        $this->dispatch(new StopShuttleCommand($player->getId(), new \App\Ship\ValueObject\ShipId($shipId)));
        $io->success('Pendeln beendet. Schiff und Fracht bleiben, wo sie sind, ein laufender Flug geht zu Ende.');

        return true;
    }

    private function attackNest(SymfonyStyle $io, Player $player): bool
    {
        $choices = [];
        $nests = [];
        foreach ($this->exploration->exploredSystems($player) as $system) {
            foreach ($this->nestOverview->nestsOf($player, $system) as $nest) {
                if ($nest->isStanding()) {
                    $nests[$nest->id] = $nest;
                    $choices[$nest->id] = sprintf('%s, %s (%s)', $nest->label, $system->getName(), $nest->describe());
                }
            }
        }
        if ($choices === []) {
            $io->note('In deinen erkundeten Systemen steht gerade kein Piratennest.');

            return true;
        }
        $nest = $nests[$this->pick($io, 'Piratennest', $choices)];
        if ($nest->blocker !== null) {
            $io->warning($nest->blocker);

            return true;
        }
        $fleetId = $this->pick($io, 'Flotte', $nest->fleets);
        $this->lastActionParams = ['nest_id' => $nest->id, 'fleet_id' => $fleetId];

        $battle = $this->dispatch(new AttackNestCommand($player->getId(), new \App\Fleet\ValueObject\FleetId($fleetId), new \App\POI\ValueObject\PoiId($nest->id)));
        $report = BattleReport::forNest($battle, $battle->getDefenderNest());
        BattleReport::isWon($battle) ? $io->success($report) : $io->warning($report);

        return true;
    }

    private function nestDetail(Player $player, PirateNest $nest): string
    {
        $status = $this->nestOverview->statusOf($player, $nest);

        return sprintf('%s, %s', $status->describe(), $status->isStanding() ? 'steht' : sprintf('zerstört, zurück in %s', $status->getReturnsInLabel()));
    }

    private function colonizePlanet(SymfonyStyle $io, Player $player): bool
    {
        // Find Colony-Ships
        $colonyShips = [];
        foreach ($player->getPlanets() as $planet) {
            foreach ($this->shipRepository->findByPlanet($planet) as $ship) {
                if ($ship->getType() === ShipType::COLONY_SHIP && $ship->isReady($this->clock->now())) {
                    $colonyShips[] = $ship;
                }
            }
        }
        if ($colonyShips === []) {
            $io->note('Kein fertiges Kolonieschiff.');

            return true;
        }

        $shipChoices = [];
        foreach ($colonyShips as $s) {
            $shipChoices[$s->getId()->__toString()] = sprintf('%s auf %s', ObjectLabel::ship($s), $this->planetLabel($s->getPlanet()));
        }
        $shipIdStr = $this->pick($io, 'Kolonieschiff', $shipChoices);
        $shipId = new \App\Ship\ValueObject\ShipId($shipIdStr);

        $escortIds = $this->chooseEscorts($io, $this->shipRepository->find($shipId));

        // T-363: Freie Planeten der erkundeten Systeme
        $explored = $this->exploration->exploredSystems($player);
        $unclaimed = array_filter(
            $this->planetRepository->findAll(),
            static fn (Planet $p): bool => $p->getPlayer() === null && ($p->getSolarSystem() === null || isset($explored[(string) $p->getSolarSystem()->getId()])),
        );
        if ($unclaimed === []) {
            $io->note('In den erkundeten Systemen ist kein Planet frei. Eine Systemsonde zeigt dir weitere.');

            return true;
        }

        $targetChoices = [];
        $previews = [];
        foreach ($unclaimed as $p) {
            $preview = $previews[(string) $p->getId()] = $this->colonize->preview($shipId, $p->getId(), $escortIds);
            $targetChoices[$p->getId()->__toString()] = sprintf(
                '%s%s — %s%s%s%s%s',
                $this->planetLabel($p),
                $p->isRuin() ? ', ' . ObjectLabel::free($p) : '',
                $preview->durationSeconds === null
                    ? 'kein Flug'
                    : sprintf('Flug %s, %s, je %d Wasser, Nahrung und Sauerstoff', $this->durationLabel($preview->durationSeconds), self::ticks($preview->ticks), $preview->supplies),
                $preview->segments === [] ? '' : sprintf(' (%s)', implode('; ', array_map(fn (FlightSegment $segment): string => $this->segmentLabel($player, $segment), $preview->segments))),
                $preview->stops === [] ? '' : sprintf(' über %s', $this->planetList($preview->stops)),
                $this->cargoLabel(', aus der Fracht der Transporter', $preview->cargoUse),
                $preview->cause === null ? '' : sprintf(' [nicht möglich: %s]', $this->refusals->for($preview->cause)),
            );
        }
        $targetIdStr = $this->pick($io, 'Zielplanet', $targetChoices);

        $this->lastActionParams = [
            'ship_id' => $shipIdStr,
            'target_planet_id' => $targetIdStr,
            'escort_ids' => array_map(strval(...), $escortIds),
        ];
        $chosenStops = null;
        if ($previews[$targetIdStr]->stops !== []) {
            [, $chosenStops] = $this->chooseRoute($io, $player, $this->colonize->suggestions($shipId, new \App\Planet\ValueObject\PlanetId($targetIdStr), $escortIds));
        }
        $fleet = $this->dispatch(new ColonizePlanetCommand(
            shipId: $shipId,
            targetPlanetId: new \App\Planet\ValueObject\PlanetId($targetIdStr),
            escortIds: $escortIds,
            stops: $chosenStops,
        ));
        $io->success(sprintf(
            'Kolonieschiff unterwegs nach %s — %s %s.',
            $this->planetLabel($this->planetRepository->find(new \App\Planet\ValueObject\PlanetId($targetIdStr))),
            $fleet->isFlyingToStopover() ? 'erster Zwischenstopp erreicht' : 'die Kolonie entsteht bei Ankunft am',
            $fleet->getArrivedAt()?->format('Y-m-d H:i:s'),
        ));

        return true;
    }

    /**
     * T-328: Transporter am Planeten des Kolonieschiffs, mit Komma getrennt, leer für keine. Fragt nur, wenn es welche gibt.
     *
     * @return list<\App\Ship\ValueObject\ShipId>
     */
    private function chooseEscorts(SymfonyStyle $io, \App\Ship\Model\Ship $colonyShip): array
    {
        $choices = [];
        foreach ($this->shipRepository->findByPlanet($colonyShip->getPlanet()) as $ship) {
            if ($ship->isTransport() && $ship->isReady($this->clock->now())) {
                $cargo = $ship->getCargo();
                $choices[(string) $ship->getId()] = sprintf(
                    '%s, Fracht Wasser %d, Nahrung %d, Sauerstoff %d',
                    ObjectLabel::ship($ship),
                    ...array_map($cargo->getResource(...), \App\Ship\Model\Ship::TANK_RESOURCES),
                );
            }
        }
        if ($choices === []) {
            return [];
        }

        $selected = $this->pickMany($io, 'Begleiter, sie versorgen die Flotte aus ihrer Fracht und bleiben bei der Kolonie (mit Komma getrennt)', 'ohne Begleiter', $choices);

        return array_map(static fn (string $id): \App\Ship\ValueObject\ShipId => new \App\Ship\ValueObject\ShipId($id), $selected);
    }

    private function abortColonyFlight(SymfonyStyle $io, Player $player): bool
    {
        $choices = [];
        foreach ($this->fleetRepository->findOutboundColonyFlights($player) as $fleet) {
            $choices[(string) $fleet->getId()] = sprintf(
                '%s (Ziel %s, Ankunft %s)',
                ObjectLabel::fleet($fleet),
                $this->planetLabel($fleet->getDestination()),
                $fleet->isWaitingAtStopover() ? 'wartet' : $fleet->getArrivedAt()?->format('Y-m-d H:i:s'),
            );
        }
        if ($choices === []) {
            $io->note('Kein Kolonieschiff ist zu einem Planeten unterwegs.');

            return true;
        }

        $fleetId = $this->pick($io, 'Kolonieflug', $choices);
        $this->lastActionParams = ['fleet_id' => $fleetId];
        $fleet = $this->dispatch(new AbortColonyFlightCommand($player->getId(), new \App\Fleet\ValueObject\FleetId($fleetId)));
        $io->success($fleet->getColonyFlight() === null
            ? 'Das Kolonieschiff bricht mit seiner Ladung ab — es bleibt am Zwischenstopp.'
            : sprintf('Das Kolonieschiff kehrt mit seiner Ladung zurück — Ankunft %s.', $fleet->getArrivedAt()?->format('Y-m-d H:i:s')));

        return true;
    }

    /** T-293 */
    private function distanceLabel(Player $player, SolarSystem $system): string
    {
        $label = HomeDistance::of($player)->label($system);

        return $label === null ? '' : ' — ' . $label;
    }

    private static function ticks(int $ticks): string
    {
        return sprintf($ticks === 1 ? '%d Tick' : '%d Ticks', $ticks);
    }

    private function tickForward(SymfonyStyle $io, Player $player): bool
    {
        $steps = [];
        foreach (TimeStep::cases() as $step) {
            $steps[$step->value] = $step->getLabel();
        }
        $steps['seconds'] = 'Sekunden eingeben';
        $choice = $this->pick($io, 'Uhr vorstellen um', $steps, $steps);
        $seconds = TimeStep::tryFrom($choice)?->getSeconds() ?? (int) $this->askAmount($io, 'Sekunden', '900');
        $result = $this->timeAdvance->advance($player->getId(), $seconds);

        $this->lastActionParams = [
            'advance_seconds' => $seconds,
            'ticks_processed' => $result->ticksProcessed,
            'ticks_pending' => $result->ticksPending,
            'fleets_arrived' => $result->fleetsArrived,
            'salvages_processed' => $result->salvagesProcessed,
            'systems_discovered' => $result->systemsDiscovered,
            'systems_explored' => $result->systemsExplored,
            'research_completed' => $result->researchCompleted,
            'crew_trained' => $result->crewTrained,
        ];

        $io->success(sprintf(
            'Vorgespult um %d s — Uhr: %s | Ticks: %d | Flotten angekommen: %d | Bergungen: %d | Systeme entdeckt: %d | Systeme erkundet: %d | Forschungen fertig: %d | Crew ausgebildet: %d',
            $seconds,
            $result->now->format('Y-m-d H:i:s'),
            $result->ticksProcessed,
            $result->fleetsArrived,
            $result->salvagesProcessed,
            $result->systemsDiscovered,
            $result->systemsExplored,
            $result->researchCompleted,
            $result->crewTrained,
        ));
        if ($result->ticksPending > 0) {
            $io->warning(sprintf('Es stehen noch %d Ticks aus. Der Hintergrundlauf oder das nächste Vorspulen holt sie nach.', $result->ticksPending));
        }
        foreach ($this->statusService->getStatus($player->getId())->planets as $planet) {
            $this->showSupplyWarnings($io, $planet, sprintf(' (Planet %s)', $this->planetLabel($this->planetOf($player, $planet->id))));
        }
        $this->showResearchQueue($io, $this->playerRepository->find($player->getId()) ?? $player);

        return true;
    }

    /** T-259: Mangelwarnung aus dem Status, eine Zeile je Auslöser. */
    private function showSupplyWarnings(SymfonyStyle $io, PlanetStatus $planet, string $where = ''): void
    {
        foreach ($planet->supplyWarnings as $warning) {
            $good = $warning->resource->getLabel();
            if ($warning->ticksLeft !== null) {
                $io->text(sprintf('  <fg=red>WARNUNG %s%s: Vorrat und Produktion reichen noch %d Ticks.</>', $good, $where, $warning->ticksLeft));
            }
            if ($warning->capNotCovered) {
                $io->text(sprintf('  <fg=red>WARNUNG %s%s: Die fertigen Versorger reichen nicht für die Wohnraum-Grenze.</>', $good, $where));
            }
        }
    }

    /** T-303: Vorgemerkte Forschungen und warum die erste wartet. */
    /** T-365: Erst was läuft, dann was wartet, in Startreihenfolge. */
    private function showBuildQueue(SymfonyStyle $io, PlanetStatus $planet): void
    {
        $io->text(sprintf(
            '  Bauschlange: baut %d/%d, wartend %d/%d',
            $planet->buildsRunning,
            $planet->buildsRunningCap,
            count($planet->buildQueue),
            $planet->buildQueueCap,
        ));
        foreach ($planet->getRunningBuildings() as $building) {
            $io->text(sprintf(
                '    läuft: %s %s Stufe %d, noch %s',
                $building->getJob()->getLabel(),
                $building->type->getLabel(),
                $building->level,
                $building->getRemainingLabel(),
            ));
        }
        foreach ($planet->buildQueue as $i => $order) {
            $io->text(sprintf(
                '    %d. wartet: %s%s',
                $i + 1,
                $order->getLabel(),
                $order->blocker === null ? '' : sprintf(' <fg=red>%s</>', $order->blocker),
            ));
        }
    }

    private function showResearchQueue(SymfonyStyle $io, Player $player): void
    {
        foreach ($this->researchQueue->list($player) as $i => $item) {
            if ($i === 0) {
                $io->text('Vorgemerkte Forschung:');
            }
            $io->text(sprintf(
                '  %d. %s Stufe %d%s',
                $i + 1,
                $this->researchName($item->nodeSlug),
                $item->targetLevel,
                $item->cause === null ? '' : sprintf(' <fg=red>wartet: %s</>', $this->refusals->for($item->cause)),
            ));
        }
    }

    private function removeQueuedResearch(SymfonyStyle $io, Player $player): bool
    {
        $items = $this->researchQueue->list($player);
        if ($items === []) {
            $io->note('Keine Forschung vorgemerkt.');

            return true;
        }

        $choices = [];
        foreach ($items as $i => $item) {
            $choices[$i + 1] = sprintf('%s Stufe %d', $this->researchName($item->nodeSlug), $item->targetLevel);
        }
        $item = $items[(int) $this->pick($io, 'Vormerkung entfernen', $choices) - 1];

        $this->lastActionParams = ['node_slug' => $item->nodeSlug, 'entry_id' => (string) $item->id];
        $this->dispatch(new RemoveQueuedResearchCommand($player->getId(), $item->id));
        $io->success(sprintf('Vormerkung entfernt: %s', $this->researchName($item->nodeSlug)));

        return true;
    }

    /** @param bool $queue T-303: vormerken statt sofort starten */
    private function doResearch(SymfonyStyle $io, Player $player, bool $queue = false): bool
    {
        $io->section($queue ? 'Forschung vormerken' : 'Forschung');
        if ($queue) {
            $io->text(sprintf('Bezahlt wird erst beim Start. Kosten nach heutigem Stand, höchstens %d Einträge.', ResearchQueueService::PLACES));
            $this->showResearchQueue($io, $player);
            $io->newLine();
        }

        // Aktive Forschung anzeigen
        $active = $this->activeResearchRepository->findActiveForPlayer($player);
        $now = $this->clock->now();
        if ($active !== null) {
            $remaining = max(0, $active->getFinishedAt()->getTimestamp() - $now->getTimestamp());
            $io->text(sprintf(
                'Aktiv: <info>%s</info> Stufe %d → fertig %s (in %d s)',
                $this->researchName($active->getNodeSlug()),
                $active->getTargetLevel(),
                $active->getFinishedAt()->format('Y-m-d H:i:s'),
                $remaining,
            ));
            $io->newLine();
        }

        // Bisherige Levels anzeigen
        $known = $this->playerResearchRepository->findByPlayer($player);
        if ($known !== []) {
            $io->text('Bereits erforscht:');
            foreach ($known as $r) {
                $io->text(sprintf('  %s — Stufe %d', $this->researchName($r->getNodeSlug()), $r->getLevel()));
            }
            $io->newLine();
        }

        // T-025c Multi-Lab Opt-In — Player wählt Primary + Booster
        $labs = $this->startResearchService->listReadyLabs($player, $now);
        if ($labs === []) {
            $io->note($this->refusals->for(new ResearchLabMissingException()));

            return true;
        }

        // Schritt 1: Primary-Lab
        $primaryChoices = [];
        foreach ($labs as $entry) {
            $key = (string) $entry['planet']->getId();
            $primaryChoices[$key] = sprintf('%s (Labor Stufe %d)', $this->planetLabel($entry['planet']), $entry['labLevel']);
        }
        $primaryKey = $this->pick($io, 'Hauptlabor', $primaryChoices, default: (string) array_key_first($primaryChoices));
        $primaryEntry = null;
        foreach ($labs as $entry) {
            if ((string) $entry['planet']->getId() === $primaryKey) {
                $primaryEntry = $entry;
                break;
            }
        }
        if ($primaryEntry === null) {
            $io->error('Die Wahl des Hauptlabors ist ungültig.');

            return true;
        }
        $primaryPlanetId = $primaryEntry['planet']->getId();
        $primaryLvl = $primaryEntry['labLevel'];

        // Schritt 2: Booster-Labs (nur wenn weitere Labs verfügbar)
        $boosterIds = [];
        $boosterLvls = [];
        $remainingLabs = array_filter(
            $labs,
            fn (array $entry): bool => (string) $entry['planet']->getId() !== $primaryKey,
        );
        if ($remainingLabs !== []) {
            $boosterChoices = [];
            foreach ($remainingLabs as $entry) {
                $boosterChoices[(string) $entry['planet']->getId()] = sprintf('%s (Labor Stufe %d)', $this->planetLabel($entry['planet']), $entry['labLevel']);
            }
            $selected = $this->pickMany($io, 'Hilfslabore (mit Komma getrennt, leer = keine)', 'ohne Hilfslabore', $boosterChoices);
            foreach ($remainingLabs as $entry) {
                if (in_array((string) $entry['planet']->getId(), $selected, true)) {
                    $boosterIds[] = $entry['planet']->getId();
                    $boosterLvls[] = $entry['labLevel'];
                }
            }
        }

        $effectiveLab = $this->researchTree->computeEffectiveLabLevel($primaryLvl, $boosterLvls);
        $io->text(sprintf(
            'Hauptlabor Stufe %d + %d Hilfslabore → wirksame Laborstufe <info>%.3f</info>',
            $primaryLvl,
            count($boosterLvls),
            $effectiveLab,
        ));
        $io->newLine();

        // Schritt 3: Node-Auswahl mit Cost-Preview
        $choices = [];
        $costs = [];
        $planets = array_values($player->getPlanets()->toArray());
        foreach ($this->researchTree->all() as $node) {
            $currentLevel = $queue
                ? $this->researchQueue->nextLevel($player, $node->slug) - 1
                : $this->startResearchService->getPlayerResearchLevel($player, $node->slug);

            if (!$node->allowsLevel($currentLevel + 1)) {
                $choices[$node->slug] = sprintf('%s [höchste Stufe %d]', $node->name, $node->maxLevel);
                continue;
            }
            $targetLevel = $currentLevel + 1;
            $cost = $this->researchDurationConfig->resourceCost($node, $targetLevel, $primaryLvl, $boosterLvls);
            $duration = $this->researchDurationConfig->durationSeconds($node, $targetLevel, $effectiveLab);
            $costParts = [];
            foreach ($cost as $resVal => $amount) {
                $costParts[] = sprintf('%d %s', $amount, ResourceType::from($resVal)->getLabel());
            }
            $costParts[] = sprintf('%d min', (int) round($duration / 60));
            $costs[$node->slug] = $cost;
            $choices[$node->slug] = sprintf('%s Stufe %d (%s)', $node->name, $targetLevel, implode(', ', $costParts))
                . $this->storageMarker($planets, $cost);
        }
        if ($choices === []) {
            $io->note('Keine Forschung verfügbar.');

            return true;
        }

        $names = [];
        foreach (array_keys($choices) as $key) {
            $names[$key] = $this->researchName($key);
        }
        $slug = $this->pick($io, $queue ? 'Forschung vormerken' : 'Forschung starten', $choices, $names);

        $this->lastActionParams = [
            'node_slug' => $slug,
            'primary_planet_id' => (string) $primaryPlanetId,
            'booster_planet_ids' => array_map(static fn ($id) => (string) $id, $boosterIds),
        ];

        if ($queue) {
            $started = $this->dispatch(new QueueResearchCommand($player->getId(), (string) $slug, $primaryPlanetId, $boosterIds));
            $io->success($started === null
                ? sprintf('Forschung vorgemerkt: %s', $this->researchName($slug))
                : sprintf('Forschung gestartet: %s', $this->researchName($started->getNodeSlug())));
            $this->showResearchQueue($io, $player);

            return true;
        }

        $this->attemptedCost = [$planets, $costs[(string) $slug] ?? []];
        $this->dispatch(new StartResearchCommand(
            $player->getId(),
            (string) $slug,
            $primaryPlanetId,
            $boosterIds,
        ));
        $io->success(sprintf('Forschung gestartet: %s', $this->researchName($slug)));

        return true;
    }

    private function trainCaptain(SymfonyStyle $io, Player $player): bool
    {
        $io->section('Captain ausbilden (Akademie)');

        $crewList = $this->crewRepository->findByPlayer($player);
        $aliveCount = 0;
        foreach ($crewList as $c) {
            if ($c->getStatus() !== \App\Crew\ValueObject\CrewStatus::DEAD) {
                ++$aliveCount;
            }
        }
        $cap = $player->getCrewCap($this->clock->now());
        $io->text(sprintf('Kader: <info>%d/%d</info>', $aliveCount, $cap));

        if ($aliveCount >= $cap) {
            $io->warning($this->refusals->for(new \App\Crew\Exception\CrewCapReachedException($aliveCount, $cap)));
            return true;
        }
        if (!$player->hasAnyAcademy($this->clock->now())) {
            $io->warning($this->refusals->for(new \App\Crew\Exception\MissingAcademyException()));
            return true;
        }

        $crew = $this->dispatch(new \App\Crew\Command\StartCrewTrainingCommand($player->getId()));
        $this->lastActionParams = ['crew_id' => (string) $crew->getId()];
        $io->success(sprintf(
            'Ausbildung gestartet: %s — fertig %s',
            ObjectLabel::crew($crew),
            $crew->getTrainingFinishedAt()->format('Y-m-d H:i:s'),
        ));

        return true;
    }

    private function assignCaptain(SymfonyStyle $io, Player $player): bool
    {
        $io->section('Captain zuweisen');

        $idleCrew = array_values(array_filter(
            $this->crewRepository->findIdleByPlayer($player),
            fn ($c) => $c->getType() === \App\Crew\ValueObject\CrewType::CAPTAIN,
        ));
        if ($idleCrew === []) {
            $io->warning('Kein freier Captain verfügbar.');
            return true;
        }
        $ships = $this->collectPlayerShips($player);
        if ($ships === []) {
            $io->warning('Kein eigenes Schiff verfügbar.');
            return true;
        }

        $crewChoices = [];
        foreach ($idleCrew as $c) {
            $crewChoices[(string) $c->getId()] = sprintf('%s Stufe %d', ObjectLabel::crew($c), $c->getLevel());
        }
        $crewId = $this->pick($io, 'Captain', $crewChoices);

        $shipChoices = [];
        foreach ($ships as $s) {
            $shipChoices[(string) $s->getId()] = sprintf('%s auf %s', ObjectLabel::ship($s), $this->planetLabel($s->getPlanet()));
        }
        $shipId = $this->pick($io, 'Schiff', $shipChoices);

        $this->dispatch(new \App\Crew\Command\AssignCrewCommand(
            new \App\Crew\ValueObject\CrewId($crewId),
            new \App\Ship\ValueObject\ShipId($shipId),
        ));
        $io->success('Captain zugewiesen.');

        return true;
    }

    private function boostCaptain(SymfonyStyle $io, Player $player): bool
    {
        $io->section(sprintf('Captain fördern (500 %s + 100 %s → +500 XP, 24 h Pause)', ResourceType::IRON_BAR->getLabel(), ResourceType::CHIP->getLabel()));

        $crewList = $this->crewRepository->findByPlayer($player);
        $eligible = array_values(array_filter(
            $crewList,
            fn ($c) => $c->getType() === \App\Crew\ValueObject\CrewType::CAPTAIN
                   && $c->getStatus() !== \App\Crew\ValueObject\CrewStatus::DEAD
                   && $c->getStatus() !== \App\Crew\ValueObject\CrewStatus::TRAINING,
        ));
        if ($eligible === []) {
            $io->warning('Kein Captain lässt sich fördern (er muss frei oder eingesetzt sein).');
            return true;
        }

        $choices = [];
        foreach ($eligible as $c) {
            $choices[(string) $c->getId()] = sprintf(
                '%s Stufe %d, %d XP [%s]',
                ObjectLabel::crew($c),
                $c->getLevel(),
                $c->getXp(),
                $c->getStatus()->getLabel(),
            );
        }
        $crewId = $this->pick($io, 'Captain fördern', $choices);

        $this->dispatch(new \App\Crew\Command\BoostCrewCommand(
            new \App\Crew\ValueObject\CrewId($crewId),
        ));
        $io->success('Gefördert: +500 XP, 24 h Pause.');

        return true;
    }

    /**
     * @return list<\App\Ship\Model\Ship>
     */
    private function collectPlayerShips(Player $player): array
    {
        $result = [];
        foreach ($player->getPlanets() as $planet) {
            $result = array_merge($result, $this->shipRepository->findByPlanet($planet));
        }

        return $result;
    }

    private function manageStargate(SymfonyStyle $io, Player $player): bool
    {
        $io->section('Sternentor');
        $actions = [];
        foreach ($this->stargateOverview->stages($player) as $stage) {
            $io->text(sprintf('<info>Stufe %d: %s</info> — %s', $stage->number, $stage->name, $stage->state->getLabel()));
            foreach ($stage->goods as $good) {
                $io->text(sprintf('  %s: %d von %d geliefert', $good['resource']->getLabel(), $good['delivered'], $good['amount']));
                if ($good['forecast'] !== null) {
                    $io->text(sprintf('    %s', $good['forecast']));
                }
            }
            $io->text(sprintf('  Belohnung: %s', $stage->reward));
            if ($stage->blocker !== null) {
                $io->text(sprintf('  %s', $stage->blocker));
            }
            $actions += match (true) {
                $stage->canStart() => [(string) $stage->number => sprintf('Stufe %d beginnen', $stage->number)],
                $stage->canPause() => ['pause' => 'Pausieren'],
                $stage->canResume() => ['resume' => 'Fortsetzen'],
                default => [],
            };
        }
        if ($actions === []) {
            return true;
        }

        $action = $this->pick($io, 'Was tun', $actions, $actions);
        $this->lastActionParams = ['action' => $action];
        if ($action === 'pause' || $action === 'resume') {
            $this->dispatch(new SetStargatePausedCommand($player->getId(), $action === 'pause'));
            $io->success($action === 'pause' ? 'Sternentor pausiert. Was schon eingeliefert ist, bleibt.' : 'Sternentor fortgesetzt. Ab dem nächsten Tick nimmt es wieder Güter.');

            return true;
        }
        $this->dispatch(new StartStargateStageCommand($player->getId(), (int) $action));
        $io->success(sprintf('Stufe %d begonnen. Ab dem nächsten Tick nimmt das Sternentor die Güter von deinem Heimatplaneten.', $action));

        return true;
    }

    private function setBackground(SymfonyStyle $io, Player $player): bool
    {
        $io->section('Herkunft wählen (DAUERHAFT)');

        $current = $player->getBackground();
        if ($current !== null) {
            $io->warning(sprintf(
                'Die Herkunft ist schon gewählt: %s (%s). Ändern lässt sie sich nicht.',
                $current->getDisplayName(),
                $current->getDescription(),
            ));
            $this->lastActionParams = ['already_set' => $current->value];

            return true;
        }

        $choices = [];
        foreach (\App\Player\ValueObject\PlayerBackground::cases() as $bg) {
            $choices[$bg->value] = sprintf('%s — %s', $bg->getDisplayName(), $bg->getDescription());
        }
        $io->note('Hinweis: Die Wirkungen sind noch nicht aktiv, gespeichert wird nur die Wahl.');
        $names = [];
        foreach (\App\Player\ValueObject\PlayerBackground::cases() as $bg) {
            $names[$bg->value] = $bg->getDisplayName();
        }
        $slug = $this->pick($io, 'Herkunft', $choices, $names);
        $background = \App\Player\ValueObject\PlayerBackground::from($slug);

        if (!$this->confirm($io, sprintf('DAUERHAFT wählen: %s?', $background->getDisplayName()), false)) {
            $this->lastActionParams = ['confirmed' => false, 'background' => $background->value];

            return true;
        }

        $this->dispatch(new \App\Player\Command\SetPlayerBackgroundCommand(
            $player->getId(),
            $background,
        ));
        $this->lastActionParams = ['confirmed' => true, 'background' => $background->value];
        $io->success(sprintf('Herkunft gewählt: %s', $background->getDisplayName()));

        return true;
    }

    private function resetSession(SymfonyStyle $io, Player $player): bool
    {
        if (!$this->confirm($io, 'Wirklich alles löschen und neu beginnen?', false)) {
            $this->lastActionParams = ['confirmed' => false];

            return true;
        }
        $backup = $this->logger->backupOnReset();
        if ($backup !== null) {
            $io->text(sprintf('Bisheriges Demo-Log gesichert als %s', basename($backup)));
        }
        $newPlayer = $this->demoSession->reset();
        // T-169: signalisiere Main-Loop, dass der referenzierte $player ungültig
        // ist und durch den frisch erzeugten ersetzt werden muss.
        $this->pendingPlayerSwap = $newPlayer;
        $this->lastActionParams = [
            'confirmed' => true,
            'new_player_id' => (string) $newPlayer->getId(),
        ];

        $io->success(sprintf('Demo zurückgesetzt. Neuer %s.', ObjectLabel::player($newPlayer)));

        return true;
    }

    private function choosePlayerPlanet(SymfonyStyle $io, Player $player): ?\App\Planet\Model\Planet
    {
        $planets = $player->getPlanets()->toArray();
        if ($planets === []) {
            $io->note('Keine Planeten — setze die Demo zurück.');

            return null;
        }
        if (count($planets) === 1) {
            return $planets[0];
        }
        $choices = [];
        foreach ($planets as $p) {
            $choices[$p->getId()->__toString()] = $this->planetLabel($p);
        }
        $idStr = $this->pick($io, 'Planet', $choices);

        return $this->planetRepository->find(new \App\Planet\ValueObject\PlanetId($idStr));
    }

    private function chooseDockedFleet(SymfonyStyle $io, Player $player): ?\App\Fleet\Model\Fleet
    {
        $fleets = array_filter(
            $this->fleetRepository->findAll(),
            fn ($f) => $f->getPlayer()->getId()->equals($player->getId()) && $f->getStatus() === FleetStatus::DOCKED,
        );
        if ($fleets === []) {
            $io->note('Keine angedockte Flotte.');

            return null;
        }
        $choices = [];
        foreach ($fleets as $f) {
            $choices[$f->getId()->__toString()] = sprintf('%s auf %s (Schiffe=%d)', ObjectLabel::fleet($f), $this->planetLabel($f->getOriginPlanet()), $f->getShips()->count());
        }
        $idStr = $this->pick($io, 'Flotte', $choices);

        return $this->fleetRepository->find(new \App\Fleet\ValueObject\FleetId($idStr));
    }

    /** @param bool $withSalvage T-396: auch Bergungsschiffe, hinter den Transportern */
    private function chooseTransportShip(SymfonyStyle $io, Player $player, bool $withSalvage = false): ?\App\Ship\Model\Ship
    {
        $ships = $salvagers = [];
        foreach ($player->getPlanets() as $planet) {
            foreach ($this->shipRepository->findByPlanet($planet) as $ship) {
                if (!$ship->isReady($this->clock->now())) {
                    continue;
                }
                if ($ship->getType()->isTransport()) {
                    $ships[] = $ship;
                } elseif ($withSalvage && $ship->getType()->isSalvage()) {
                    $salvagers[] = $ship;
                }
            }
        }
        $ships = [...$ships, ...$salvagers];
        if ($ships === []) {
            $io->note($withSalvage ? 'Kein fertiger Transporter und kein fertiges Bergungsschiff.' : 'Kein fertiger Transporter.');

            return null;
        }
        $choices = [];
        foreach ($ships as $s) {
            $choices[$s->getId()->__toString()] = sprintf('%s auf %s (Fracht %d/%d m³)', ObjectLabel::ship($s), $this->planetLabel($s->getPlanet()), $s->getCargoVolumeUsed(), $s->getCargoVolumeCapacity());
        }
        $idStr = $this->pick($io, $withSalvage ? 'Schiff' : 'Transporter', $choices);

        return $this->shipRepository->find(new \App\Ship\ValueObject\ShipId($idStr));
    }

    private function chooseSalvageShip(SymfonyStyle $io, Player $player, bool $requireActive = false): ?\App\Ship\Model\Ship
    {
        $ships = [];
        foreach ($player->getPlanets() as $planet) {
            foreach ($this->shipRepository->findByPlanet($planet) as $ship) {
                if (!$ship->getType()->isSalvage() || !$ship->isReady($this->clock->now())) {
                    continue;
                }
                if ($requireActive && !$ship->isSalvaging()) {
                    continue;
                }
                $ships[] = $ship;
            }
        }
        if ($ships === []) {
            $io->note($requireActive ? 'Kein Schiff birgt gerade.' : 'Kein fertiges Bergungsschiff.');

            return null;
        }
        $choices = [];
        foreach ($ships as $s) {
            $extra = $s->isSalvaging() ? ' [birgt]' : '';
            $choices[$s->getId()->__toString()] = sprintf('%s auf %s%s', ObjectLabel::ship($s), $this->planetLabel($s->getPlanet()), $extra);
        }
        $idStr = $this->pick($io, 'Bergungsschiff', $choices);

        return $this->shipRepository->find(new \App\Ship\ValueObject\ShipId($idStr));
    }

    /**
     * T-343, T-383: Auswahl, deren Schlüssel nie angezeigt werden (Enum-Werte, Kennungen). Gezeigt wird eine laufende
     * Nummer, angenommen werden Nummer, Name oder ganze Zeile. 0 führt zurück, leere Eingabe ohne Vorgabe auch.
     *
     * @param array<int|string, string> $labels Wert => Zeile
     * @param array<int|string, string> $names Wert => deutscher Name
     *
     * @throws SelectionCancelledException
     */
    private function pick(SymfonyStyle $io, string $question, array $labels, array $names = [], ?string $default = null): string
    {
        $values = array_keys($labels);
        $numbered = $values === [] ? [] : array_combine(range(1, count($labels)), array_values($labels));
        $numbered[0] = self::BACK;
        $position = $default === null ? false : array_search($default, array_map(strval(...), $values), true);

        $choice = new ChoiceQuestion($question, $numbered, $position === false ? null : $position + 1);
        $choice->setValidator(function (mixed $answer) use ($values, $labels, $names): ?string {
            $answer = trim((string) $answer);

            return $this->isBack($answer) ? null : $this->match($answer, $values, $labels, $names);
        });

        return $io->askQuestion($choice) ?? throw new SelectionCancelledException();
    }

    /**
     * T-328, T-356, T-383: Mehrfachauswahl mit Komma, Vorgabe "keine".
     *
     * @param non-empty-array<string, string> $labels Kennung => Zeile
     *
     * @return list<string> gewählte Kennungen
     *
     * @throws SelectionCancelledException
     */
    private function pickMany(SymfonyStyle $io, string $question, string $noneLabel, array $labels): array
    {
        $values = array_keys($labels);
        $choices = ['keine' => $noneLabel] + array_combine(range(1, count($labels)), array_values($labels));
        $choices[0] = self::BACK;

        $choice = new ChoiceQuestion($question, $choices, 'keine');
        // Ohne setMultiselect prüft der eigene Validator die ganze Zeile; die Vorgabe "keine" zeigt Symfony trotzdem.
        $choice->setValidator(function (mixed $answer) use ($values, $labels, $noneLabel): ?array {
            $selected = [];
            foreach (explode(',', (string) $answer) as $part) {
                $part = trim($part);
                if ($this->isBack($part)) {
                    return null;
                }
                if ($part !== 'keine' && $part !== $noneLabel) {
                    $selected[] = $this->match($part, $values, $labels, []);
                }
            }

            return array_values(array_unique($selected));
        });

        return $io->askQuestion($choice) ?? throw new SelectionCancelledException();
    }

    private function isBack(string $answer): bool
    {
        return $answer === '' || $answer === '0' || $answer === self::BACK;
    }

    /**
     * @param list<int|string> $values
     * @param array<int|string, string> $labels
     * @param array<int|string, string> $names
     */
    private function match(string $answer, array $values, array $labels, array $names): string
    {
        if (ctype_digit($answer) && isset($values[(int) $answer - 1])) {
            return (string) $values[(int) $answer - 1];
        }
        foreach ($values as $value) {
            // Eine Kennung wird nie angezeigt, aber weiter angenommen (etwa aus dem Aktions-Log).
            $isId = is_string($value) && strlen($value) === 36 && $answer === $value;
            if ($isId || $answer === ($names[$value] ?? null) || $answer === $labels[$value]) {
                return (string) $value;
            }
        }

        throw new InvalidArgumentException(sprintf(self::INVALID_ANSWER, $answer));
    }

    /** T-383: Mengenfrage, 0 führt ohne Aktion zurück. Leere Eingabe nimmt die Vorgabe. */
    private function askAmount(SymfonyStyle $io, string $question, string $default): string
    {
        $answer = trim((string) $io->ask($question . ' ([0] Zurück)', $default));
        if ($this->isBack($answer) || $answer === '-0') {
            throw new SelectionCancelledException();
        }

        return $answer;
    }

    /** @param list<ResourceType> $resources */
    private function pickResource(SymfonyStyle $io, string $question, array $resources): string
    {
        $names = $this->names($resources);

        return $this->pick($io, $question, $names, $names);
    }

    /**
     * @param array<BuildingType|ProbeType|ResourceType|ShipClass|ShipType|StorageKind> $cases
     *
     * @return array<string, string> Wert => deutscher Name
     */
    private function names(array $cases): array
    {
        $names = [];
        foreach ($cases as $case) {
            $names[$case->value] = $case->getLabel();
        }

        return $names;
    }

    /** Hauptmenü, das einzige ohne Rückweg. */
    private function choose(SymfonyStyle $io, string $question, array $choices, int|string|null $default = null): mixed
    {
        $choice = new ChoiceQuestion($question, $choices, $default);
        $choice->setErrorMessage(self::INVALID_ANSWER);

        return $io->askQuestion($choice);
    }

    /** Ja/Nein auf Deutsch, `yes` gilt weiter. T-383: 0 führt zurück, leere Eingabe nimmt die Vorgabe. */
    private function confirm(SymfonyStyle $io, string $question, bool $default): bool
    {
        $answer = trim((string) $io->ask($question . ' (ja/nein, [0] Zurück)', $default ? 'ja' : 'nein'));
        if ($this->isBack($answer)) {
            throw new SelectionCancelledException();
        }

        return preg_match('/^(j|y)/i', $answer) === 1;
    }

    private function researchName(string $slug): string
    {
        return $this->researchTree->has($slug) ? $this->researchTree->get($slug)->name : 'Unbekannte Forschung';
    }

    private function poiDetail(\App\POI\Model\Poi $poi, Player $player): string
    {
        return match (true) {
            $poi instanceof AsteroidField => sprintf('Asteroidenfeld, Inhalt %s', ObjectLabel::contents($poi)),
            $poi instanceof DebrisField => sprintf('Trümmerfeld, Inhalt %s', ObjectLabel::contents($poi)),
            $poi instanceof Nebula => sprintf('Nebel, Tarnung %d', $poi->getConcealmentLevel()),
            $poi instanceof Wormhole => 'Wurmloch',
            $poi instanceof PirateNest => $this->nestDetail($player, $poi),
            $poi instanceof SpaceStation => sprintf('Raumstation, %s', $poi->getStatus()->getLabel()),
            default => 'Unbekanntes Objekt',
        };
    }
}
