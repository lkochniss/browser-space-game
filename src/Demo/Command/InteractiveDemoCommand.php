<?php

declare(strict_types=1);

namespace App\Demo\Command;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\UpgradeBuildingCommand;
use App\Building\Exception\InsufficientResourcesException as InsufficientBuildingResources;
use App\Ship\Exception\InsufficientResourcesException as InsufficientShipResources;
use App\Probe\Exception\InsufficientResourcesException as InsufficientProbeResources;
use App\Research\Exception\InsufficientResearchResourcesException;
use App\Building\Service\BuildBuildingCommandService;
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
use App\Discovery\Repository\PlayerSystemDiscoveryRepository;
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
use App\GameState\Service\RefusalText;
use App\GameState\ValueObject\ObjectLabel;
use App\GameState\Service\StorageShortfallService;
use App\GameState\ValueObject\StorageShortfall;
use App\GameState\ValueObject\PlanetStatus;
use App\GameState\ValueObject\StorageLimitStatus;
use App\GameState\ValueObject\StorageStatus;
use App\Planet\Model\Planet;
use App\POI\Model\AsteroidField;
use App\POI\Model\DebrisField;
use App\POI\Model\Nebula;
use App\POI\Model\SpaceStation;
use App\POI\Model\Wormhole;
use App\POI\Repository\PoiRepository;
use App\Planet\Command\AbortColonyFlightCommand;
use App\Planet\Command\ColonizePlanetCommand;
use App\Planet\Command\SetStorageLimitCommand;
use App\Planet\Exception\InvalidStorageLimitException;
use App\Planet\Repository\PlanetRepository;
use App\Planet\Service\ColonizePlanetCommandService;
use App\Planet\ValueObject\CargoLanding;
use App\Probe\Service\ProbeCostConfig;
use App\Player\Model\Player;
use App\Player\Repository\PlayerRepository;
use App\Probe\Command\BuildProbeCommand;
use App\Probe\ValueObject\ProbeType;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Resource\ValueObject\StockOverflow;
use App\Ship\Command\BuildShipCommand;
use App\Ship\Command\LoadCargoCommand;
use App\Ship\Command\StartSalvageCommand;
use App\Ship\Command\StopSalvageCommand;
use App\Ship\Command\UnloadCargoCommand;
use App\Ship\Command\JettisonCargoCommand;
use App\Ship\Repository\ShipRepository;
use App\Ship\Service\ShipCostConfig;
use App\Ship\ValueObject\FleetSupplies;
use App\Ship\ValueObject\ShipType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\Repository\SolarSystemRepository;
use App\SolarSystem\ValueObject\SolarSystemId;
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
    description: 'T-082 Interactive Demo Sandbox: alle Actions im CLI-Choice-Menü.',
)]
class InteractiveDemoCommand extends Command
{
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
        private readonly \App\Ship\Service\ShipCargoVolumeConfig $shipCargoVolumeConfig,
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
        private readonly RefusalText $refusals,
        private readonly \App\Ship\Service\JettisonCargoCommandService $jettisonCargoService,
        private readonly WorldLock $worldLock,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('reset', null, InputOption::VALUE_NONE, 'Drop schema + new player');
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

        $io->note(sprintf('Auto-switch %s → demo env (Demo nutzt eigene SQLite-DB var/demo.db).', $this->kernelEnv));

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
        $io->title('Browser Space Game — Interactive Demo Sandbox');

        // T-168 Auto-Switch: Demo-Command MUSS in demo-Env laufen (eigene SQLite-DB).
        // Falls anders gestartet → in Sub-Prozess mit korrektem Env neu aufrufen
        // (cleanes Re-Exec via Symfony\Process).
        if ($this->kernelEnv !== 'demo') {
            return $this->reexecInDemoEnv($input, $output, $io);
        }

        $reset = (bool) $input->getOption('reset');
        $player = $this->setupSession($io, $reset);

        $io->success(sprintf('Demo started for Player %s (Clock: %s)', $player->getId(), $this->clock->now()->format('Y-m-d H:i:s')));

        // Main Menue Loop
        while (true) {
            $action = $io->choice('Action', $this->menuOptions(), 'Status');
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
                    'Goals' => $this->showGoals($io, $player),
                    'Galaxy Overview' => $this->showGalaxy($io, $player),
                    'Export Log' => $this->exportLog($io),
                    'Build Building' => $this->buildBuilding($io, $player),
                    'Upgrade Building' => $this->upgradeBuilding($io, $player),
                    'Cancel Build' => $this->cancelBuild($io, $player),
                    'Demolish Building' => $this->demolishBuilding($io, $player),
                    'Lagergrenzen' => $this->setStorageLimit($io, $player),
                    'Build Ship' => $this->buildShip($io, $player),
                    'Build Probe' => $this->buildProbe($io, $player),
                    'Create Fleet' => $this->createFleet($io, $player),
                    'Move Fleet' => $this->moveFleet($io, $player),
                    'Abort Flight' => $this->abortFlight($io, $player),
                    'Disband Fleet' => $this->disbandFleet($io, $player),
                    'Load Cargo' => $this->loadCargo($io, $player),
                    'Unload Cargo' => $this->unloadCargo($io, $player),
                    'Jettison Cargo' => $this->jettisonCargo($io, $player),
                    'Start Salvage' => $this->startSalvage($io, $player),
                    'Stop Salvage' => $this->stopSalvage($io, $player),
                    'Colonize Planet' => $this->colonizePlanet($io, $player),
                    'Abort Colony Flight' => $this->abortColonyFlight($io, $player),
                    'Tick Forward (advance time)' => $this->tickForward($io, $player),
                    'Forschung' => $this->doResearch($io, $player),
                    'Forschung vormerken' => $this->doResearch($io, $player, queue: true),
                    'Vormerkung entfernen' => $this->removeQueuedResearch($io, $player),
                    'Crew: Train Captain' => $this->trainCaptain($io, $player),
                    'Crew: Assign to Ship' => $this->assignCaptain($io, $player),
                    'Crew: Boost' => $this->boostCaptain($io, $player),
                    'Set Background' => $this->setBackground($io, $player),
                    'Reset Demo' => $this->resetSession($io, $player),
                    'Quit' => false,
                    default => true,
                };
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
                    $io->warning('Player no longer exists — exiting.');

                    return Command::SUCCESS;
                }
            }

            // T-082d: Action-Log nach jeder Iteration. Read-only-Actions (Status/Goals/
            // Galaxy/Export Log) werden bewusst auch geloggt — sind günstig + zeigen
            // KI späteren Spielfluss ("User hat zwischen 2 Tick-Advances 3× Status geprüft").
            if ($action !== 'Quit') {
                try {
                    $snapshot = $this->snapshotter->snapshot($player);
                    $this->logger->log($action, $this->lastActionParams, $snapshot, $success, $error);
                } catch (Throwable $logException) {
                    // Log-Failure darf Demo nicht crashen
                    $io->warning(sprintf('Log-write failed: %s', $logException->getMessage()));
                }
            }

            if ($continue === false) {
                break;
            }
        }

        $io->success('Bye.');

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
            'Goals',
            'Galaxy Overview',
            'Export Log',
            'Build Building',
            'Upgrade Building',
            'Cancel Build',
            'Demolish Building',
            'Lagergrenzen',
            'Build Ship',
            'Build Probe',
            'Create Fleet',
            'Move Fleet',
            'Abort Flight',
            'Disband Fleet',
            'Load Cargo',
            'Unload Cargo',
            'Jettison Cargo',
            'Start Salvage',
            'Stop Salvage',
            'Colonize Planet',
            'Abort Colony Flight',
            'Tick Forward (advance time)',
            'Forschung',
            'Forschung vormerken',
            'Vormerkung entfernen',
            'Crew: Train Captain',
            'Crew: Assign to Ship',
            'Crew: Boost',
            'Set Background',
            'Reset Demo',
            'Quit',
        ];
    }

    private function setupSession(SymfonyStyle $io, bool $reset): Player
    {
        $schemaExists = $this->demoSession->schemaExists();
        // Mit --reset nicht lesen: ein veralteter Spielstand soll sich verwerfen lassen.
        $player = $reset ? null : $this->demoSession->findPlayer();

        if ($player !== null) {
            $io->note(sprintf('Resuming with existing player %s. Use --reset for fresh state.', $player->getId()));

            return $player;
        }

        $io->section('Setup');
        if (!$schemaExists) {
            $io->text('Schema does not exist, creating...');
        } elseif ($reset) {
            $io->text('Resetting demo state...');
        } else {
            $io->text('First-time setup, creating fresh demo state...');
        }
        // T-082d: existierendes Action-Log nach .bak verschieben damit Vorgeschichte erhalten bleibt
        $backup = $this->logger->backupOnReset();
        if ($backup !== null) {
            $io->text(sprintf('Previous demo-log backed up to %s', basename($backup)));
        }

        return $reset ? $this->demoSession->reset() : $this->demoSession->getOrCreatePlayer();
    }

    private function showStatus(SymfonyStyle $io, Player $player): bool
    {
        $status = $this->statusService->getStatus($player->getId());

        $io->section(sprintf('Status — Player %s — Clock: %s', $status->playerId, $status->now->format('Y-m-d H:i:s')));
        $io->text(sprintf('Planets: <info>%d/%d</info>', $status->planetsUsed, $status->planetCap));
        $drives = $this->drives->drivesOf($player);
        $driveLabel = static fn (Drive $drive): string => sprintf(
            '%s (speed ×%.2f, consumption %.1f %%)',
            $drive->type->value,
            $drive->getSpeedMultiplier(),
            $drive->getConsumptionPermille() / 10,
        );
        $io->text(sprintf('Drives: in system %s, between systems %s', $driveLabel($drives->system), $drives->interstellar === null
            ? 'none (needs ftl_hyperdrive)'
            : sprintf('%s, reaches %d steps', $driveLabel($drives->interstellar), $drives->interstellar->type->getMaxSystemRange())));

        foreach ($status->planets as $planet) {
            $io->text(sprintf(
                '<info>Planet</info> %s [%s/%s] in %s',
                $planet->id,
                $planet->type->value,
                $planet->size->value,
                $planet->systemName ?? '<no-system>',
            ));
            $io->text(sprintf('  Pop: %d/%d (assigned %d)', $planet->populationTotal, $planet->populationCap, $planet->populationAssigned));
            if ($planet->isWorkforceLow()) {
                $io->text(sprintf(
                    '  <fg=red>[WORKERS LOW: %smining and refining at %d%%]</>',
                    $planet->workerDemand > 0 ? sprintf('%d of %d, ', $planet->populationTotal, $planet->workerDemand) : '',
                    (int) Rounding::floor($planet->workforceRatio * 100),
                ));
            }

            if ($planet->resources !== []) {
                $resourceLines = [];
                foreach ($planet->resources as $type => $amount) {
                    $resourceLines[] = sprintf('%s=%d', $type, $amount);
                }
                $io->text('  Resources: ' . implode(', ', $resourceLines));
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
                    $kinds = array_map(static fn (StorageKind $kind): string => $kind->getLabel(), $b->storageKinds);
                    $bLines[] = sprintf(
                        '%s L%d%s (%s)%s',
                        $b->type->value,
                        $b->level,
                        $kinds === [] ? '' : sprintf(' [%s]', implode(', ', $kinds)),
                        $b->demolishAt !== null ? 'demolishing' : ($b->ready ? 'ready' : 'building'),
                        isset($planet->supplyPercent[$b->type->value]) ? sprintf(' [Ertrag %d %%]', $planet->supplyPercent[$b->type->value]) : '',
                    );
                }
                $io->text('  Buildings: ' . implode(', ', $bLines));
            }
            $io->text(sprintf('  Build-Queue: %d/%d', $planet->buildQueueUsed, $planet->buildQueueCap));
            $io->text(sprintf('  Building-Slots: %d/%d', $planet->buildingSlotsUsed, $planet->buildingSlotCap));
            // T-065: Throttle-Tag bei Unter-Versorgung
            $powerLine = sprintf('  Power: %d/%d (ratio %.2f)', $planet->powerProduced, $planet->powerConsumed, $planet->powerRatio);
            if ($planet->isPowerLow()) {
                $powerLine .= sprintf(' <fg=red>[POWER LOW — ratio %.2f]</>', $planet->powerRatio);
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
                $extra = sprintf(' [salvaging %s]', $ship->getSalvageResourceType()?->value ?? '?');
            }
            if ($fleet !== null) {
                $extra .= sprintf(' [fleet %s]', $fleet->getId());
            }
            try {
                $reserve = $this->flightPlanner->reserveOf($ship);
                $extra .= $reserve > 0 ? sprintf(' [no refuelling here, %d of each supply kept for the way home]', $reserve) : '';
            } catch (InterSystemTravelLockedException) {
                $extra .= ' [no way home without ftl_hyperdrive]';
            }
            if ($ship->getColonySupplies() !== []) {
                $supplies = [];
                foreach ($ship->getColonySupplies() as $resource => $amount) {
                    $supplies[] = sprintf('%s=%d', $resource, $amount);
                }
                $extra .= sprintf(' [colony supplies %s]', implode(', ', $supplies));
            }
            // Abgebucht wird bei der Ankunft, angezeigt wird der Stand von jetzt.
            $used = $fleet?->isInTransit() === true ? $fleet->getUsedSupplies($now) : 0;
            $shipLines[] = sprintf(
                '  %s %s (cargo %d/%d m³, tank %d of %d)%s',
                $ship->getType()->value,
                $ship->getId(),
                FleetSupplies::cargoAt($ship, $now)->usedVolume(),
                $ship->getCargoVolumeCapacity(),
                max(0, $ship->getTankTicks() - $used),
                $drives->tankTicks($ship->getType()),
                $extra,
            );
        }
        if ($shipLines !== []) {
            $io->text('Ships:');
            foreach ($shipLines as $l) {
                $io->text($l);
            }
        }

        // Fleets
        if ($playerFleets !== []) {
            $io->text('Fleets:');
            foreach ($playerFleets as $f) {
                $statusInfo = $f->getStatus()->value;
                if ($f->isInTransit() && $f->getArrivedAt() !== null) {
                    $statusInfo .= sprintf(' (arrives %s)', $f->getArrivedAt()->format('Y-m-d H:i:s'));
                }
                $mission = match ($f->getColonyFlight()) {
                    ColonyFlight::OUTBOUND => sprintf(' — will found a colony on %s', $f->getDestination()?->getId()),
                    ColonyFlight::RETURNING => sprintf(' — colony ship returning to %s, target was not free or flight aborted', $f->getTargetPlanet()?->getId()),
                    null => '',
                };
                $io->text(sprintf('  Fleet %s [%s] ships=%d%s', $f->getId(), $statusInfo, $f->getShips()->count(), $mission . $this->routeLabel($f)));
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
                $detail = match (true) {
                    $poi instanceof AsteroidField => sprintf('asteroid contents=%d', $poi->getTotalAmount()),
                    $poi instanceof DebrisField => sprintf('debris total=%d', $poi->getTotalAmount()),
                    $poi instanceof Nebula => sprintf('nebula concealment=%d', $poi->getConcealmentLevel()),
                    $poi instanceof Wormhole => 'wormhole',
                    $poi instanceof SpaceStation => sprintf('station status=%s', $poi->getStatus()->value),
                    default => 'poi',
                };
                $poiLines[] = sprintf('  [%s] %s (%s) — %s', $sys->getName(), $poi->getId(), $detail, $poi->getName() ?? '');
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
            static fn (StockOverflow $lost): string => sprintf(
                '%d %s auf Planet %s',
                $lost->amount,
                $lost->resource->value,
                $lost->planetId,
            ),
            $overflow,
        );
        $io->warning(['Lager voll, Überschuss verfallen:', ...$lines]);
        $this->lastActionParams['storage_overflow'] = $lines;
    }

    private function exportLog(SymfonyStyle $io): bool
    {
        $io->section('Demo-Action-Log Export');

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

        foreach ($tail as $entry) {
            $ok = ($entry['success'] ?? true) ? '<info>OK</info>' : '<error>FAIL</error>';
            $action = $entry['action'] ?? '?';
            $ts = $entry['ts'] ?? '?';
            $params = $entry['params'] ?? [];
            $clock = $entry['snapshot']['clock_now'] ?? '?';
            $paramStr = $params === [] ? '' : ' ' . json_encode($params, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $error = isset($entry['error']) ? sprintf(' <error>err: %s</error>', $entry['error']) : '';
            $io->text(sprintf('  [%s] [clk %s] %s %s%s%s', $ts, $clock, $ok, $action, $paramStr, $error));
        }

        $io->newLine();
        $io->note('Vollen Log via `cat ' . $path . '` oder direkt an die KI für Tuning kopieren.');

        return true;
    }

    private function showGoals(SymfonyStyle $io, Player $player): bool
    {
        $io->section('Demo-Goals');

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
        $io->text(sprintf('Progress: <info>%d/%d</info> Goals erledigt.', $done, count($goals)));

        return true;
    }

    private function showGalaxy(SymfonyStyle $io, Player $player): bool
    {
        $io->section('Galaxy Overview');

        $allSystems = $this->solarSystemRepository->findAll();
        if ($allSystems === []) {
            $io->note('No solar systems in galaxy.');

            return true;
        }

        // T-018: nur entdeckte Systeme zeigen
        $discoveries = $this->discoveryRepository->findByPlayer($player);
        $discoveredIds = [];
        foreach ($discoveries as $d) {
            $discoveredIds[$d->getSolarSystem()->getId()->__toString()] = true;
        }

        $systems = array_filter(
            $allSystems,
            fn ($s) => isset($discoveredIds[$s->getId()->__toString()]),
        );
        $undiscoveredCount = count($allSystems) - count($systems);

        if ($systems === []) {
            $io->note('No discovered systems yet — build a Telescope to scan the galaxy.');

            return true;
        }

        if ($undiscoveredCount > 0) {
            $io->text(sprintf('<comment>%d unbekannte System(e)</comment> — Teleskop bauen für mehr Sicht.', $undiscoveredCount));
            $io->newLine();
        }

        foreach ($systems as $system) {
            $planets = $system->getPlanets()->toArray();
            $pois = $this->poiRepository->findBySolarSystem($system);

            $io->text(sprintf('<info>System</info> %s [%s]%s', $system->getName(), $system->getId(), $this->distanceLabel($player, $system)));

            // Planets
            foreach ($planets as $planet) {
                $owner = $planet->getPlayer();
                $ownerLabel = $owner === null
                    ? '<comment>unclaimed</comment>'
                    : ($owner->getId()->equals($player->getId()) ? '<info>you</info>' : 'other');
                $io->text(sprintf(
                    '  Planet %s [%s/%s] — %s',
                    $planet->getId(),
                    $planet->getType()->value,
                    $planet->getSize()->value,
                    $ownerLabel,
                ));
            }

            // POIs
            foreach ($pois as $poi) {
                $detail = match (true) {
                    $poi instanceof AsteroidField => sprintf('asteroid total=%d', $poi->getTotalAmount()),
                    $poi instanceof DebrisField => sprintf('debris total=%d', $poi->getTotalAmount()),
                    $poi instanceof Nebula => sprintf('nebula concealment=%d', $poi->getConcealmentLevel()),
                    $poi instanceof Wormhole => sprintf('wormhole twin=%s', $poi->getTwin()?->getId() ?? '?'),
                    $poi instanceof SpaceStation => sprintf('station status=%s', $poi->getStatus()->value),
                    default => 'poi',
                };
                $io->text(sprintf('  POI %s — %s', $poi->getId(), $detail));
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
                    $costParts[] = sprintf('%d %s', $amount, $rType);
                }
                $costParts[] = sprintf('%d pop', $cost->populationCost);
                $costStr = implode(', ', $costParts);
            } catch (\Throwable) {
                $costStr = 'no cost configured';
            }

            // T-331: Die Heimat zählt schon als Raumhafen
            if ($bt === BuildingType::SPACEPORT && $planet->isHomePlanet()) {
                $choices[$bt->value] = sprintf('✓ %s (the home planet already counts as one)', $bt->value);
                continue;
            }

            // T-170: Tech-Tree-Lock anzeigen
            $unlock = $this->unlockConfig->requiredResearch($bt);
            if ($unlock !== null && !$this->buildService->isUnlockedFor($player, $bt)) {
                $choices[$bt->value] = sprintf(
                    '🔒 %s (%s) — erfordert %s L%d',
                    $bt->value,
                    $costStr,
                    $unlock['slug'],
                    $unlock['level'],
                );
            } elseif ($bt->isUnique() && $planet->hasBuildingOfType($bt)) {
                // T-171: Unique bereits gebaut → Hint auf Upgrade
                $choices[$bt->value] = sprintf(
                    '✓ %s (unique, gebaut%s)',
                    $bt->value,
                    $bt->isMaxLevel(1) ? '' : ' — verwende Upgrade',
                );
            } elseif (($siteBlocker = $this->buildService->findSiteBlocker($planet, $bt, $this->clock->now())) !== null) {
                // T-340: Minen und Industriekomplex schließen sich aus
                $choices[$bt->value] = sprintf('🔒 %s (%s) — %s', $bt->value, $costStr, $this->refusals->for($siteBlocker));
            } else {
                $sizeNote = $bt->getSlotSize() > 1 ? sprintf(', %d slots', $bt->getSlotSize()) : '';
                $choices[$bt->value] = sprintf('%s (%s%s)', $bt->value, $costStr, $sizeNote);
            }
            if (!($bt->isUnique() && $planet->hasBuildingOfType($bt))) {
                $choices[$bt->value] .= $this->storageMarker([$planet], $this->buildingResourceCost($bt, 0));
            }
        }
        $type = $io->choice('Building Type', $choices);
        // $type ist hier der Display-Wert; finde den enum-Key zurück
        $enumValue = array_search($type, $choices, true);
        if ($enumValue === false) {
            $enumValue = $type;
        }
        $this->lastActionParams = [
            'planet_id' => (string) $planet->getId(),
            'building_type' => (string) $enumValue,
        ];
        $buildingType = BuildingType::from((string) $enumValue);
        $storageKind = $this->chooseStorageKind($io, $planet, $buildingType);
        $this->attemptedCost = [[$planet], $this->buildingResourceCost($buildingType, 0)];
        $this->dispatch(new BuildBuildingCommand($planet->getId(), $buildingType, $storageKind));
        $io->success(sprintf('Build started: %s on %s', $enumValue, $planet->getId()));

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
     * T-263: Kennzeichen im Auswahlmenü, leer wenn alle Kosten unter der Lagergrenze liegen.
     *
     * @param list<Planet> $planets
     * @param array<string, int> $cost
     */
    private function storageMarker(array $planets, array $cost): string
    {
        $parts = array_map(
            static fn (StorageShortfall $s): string => sprintf('%s %d', $s->resource->value, $s->limit),
            $this->storageShortfalls->find($planets, $cost, $this->clock->now()),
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
        $kind = StorageKind::from((string) $io->choice(
            sprintf('Lagerart (+%d m³)', BuildingType::DEPOT_VOLUME_PER_LEVEL),
            $choices,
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
        return sprintf('%s %d %% (%d/%d)', $limit->resource->value, $limit->percent, $limit->amount, $limit->limit);
    }

    /**
     * T-257: Bis zu welchem Anteil der Lagerart ein Rohstoff produziert wird.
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
                $choices[$limit->resource->value] = $this->storageLimitLabel($limit);
            }
        }
        $resource = ResourceType::from((string) $io->choice('Rohstoff', $choices));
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
        $io->success(sprintf('%s wird bis %d %% von %s produziert.', $resource->value, $percent, $resource->getStorageKind()->getLabel()));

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
            $io->note('Keine laufenden Bauten/Upgrades auf diesem Planeten.');

            return true;
        }

        $choices = [];
        foreach ($unfinished as $i => $b) {
            $kind = $b->getLevel() === 1 ? 'Build' : sprintf('Upgrade L%d→L%d', $b->getLevel() - 1, $b->getLevel());
            $choices[$i] = sprintf('%s %s (id=%s)', $b->getType()->value, $kind, $b->getId());
        }
        $idx = $io->choice('Bau zum Canceln', $choices);
        $idxNum = array_search($idx, $choices, true);
        $building = $unfinished[$idxNum] ?? null;
        if ($building === null) {
            $io->note('Invalid selection.');

            return true;
        }

        $this->lastActionParams = [
            'planet_id' => (string) $planet->getId(),
            'building_id' => (string) $building->getId(),
            'building_type' => $building->getType()->value,
            'level_at_cancel' => $building->getLevel(),
        ];
        $this->dispatch(new \App\Building\Command\CancelBuildCommand($planet->getId(), $building->getId()));
        $io->success(sprintf('Cancel: %s — 50%% Refund + Pop frei.', $building->getType()->value));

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
            $io->note('No buildings on this planet.');

            return true;
        }

        $choices = [];
        foreach ($buildings as $i => $b) {
            $choices[$i] = sprintf('%s L%d (id=%s)', $b->getType()->value, $b->getLevel(), $b->getId());
        }
        $idx = $io->choice('Building to demolish', $choices);
        $building = $buildings[array_search($idx, $choices, true)] ?? null;
        if ($building === null) {
            $io->note('Invalid selection.');

            return true;
        }

        $this->lastActionParams = [
            'planet_id' => (string) $planet->getId(),
            'building_id' => (string) $building->getId(),
            'building_type' => $building->getType()->value,
            'level' => $building->getLevel(),
        ];
        $building = $this->dispatch(new \App\Building\Command\DemolishBuildingCommand($planet->getId(), $building->getId()));
        $io->success(sprintf(
            'Abriss gestartet: %s, fertig %s',
            $building->getType()->value,
            $building->getDemolishAt()?->format('H:i:s') ?? '—',
        ));

        return true;
    }

    private function upgradeBuilding(SymfonyStyle $io, Player $player): bool
    {
        $planet = $this->choosePlayerPlanet($io, $player);
        if ($planet === null) {
            return true;
        }

        // T-331: Was seine höchste Stufe hat, steht nicht zur Wahl. Fortlaufende Nummern, sonst liefert choice() den Schlüssel.
        $buildings = array_values(array_filter(
            $planet->getBuildings()->toArray(),
            static fn (\App\Building\Model\Building $b): bool => !$b->getType()->isMaxLevel($b->getLevel()),
        ));
        if ($buildings === []) {
            $io->note('No buildings to upgrade on this planet.');

            return true;
        }

        $choices = [];
        foreach ($buildings as $i => $b) {
            $choices[$i] = sprintf('%s L%d (id=%s)', $b->getType()->value, $b->getLevel(), $b->getId())
                . $this->storageMarker([$planet], $this->buildingResourceCost($b->getType(), $b->getLevel()));
        }
        $idx = $io->choice('Building to upgrade', $choices);
        $idxNum = array_search($idx, $choices, true);
        $building = $buildings[$idxNum] ?? null;
        if ($building === null) {
            $io->note('Invalid selection.');

            return true;
        }

        $this->lastActionParams = [
            'planet_id' => (string) $planet->getId(),
            'building_id' => (string) $building->getId(),
            'building_type' => $building->getType()->value,
            'from_level' => $building->getLevel(),
        ];
        $storageKind = $this->chooseStorageKind($io, $planet, $building->getType());
        $this->attemptedCost = [[$planet], $this->buildingResourceCost($building->getType(), $building->getLevel())];
        $this->dispatch(new UpgradeBuildingCommand($planet->getId(), $building->getId(), $storageKind));
        $io->success(sprintf('Upgrade started: %s', $building->getType()->value));

        return true;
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
                $costParts[] = sprintf('%d %s', $amount, $rType);
            }
            $costParts[] = sprintf('%d pop', $this->shipCostConfig->getPopulationCost($st));
            $costParts[] = sprintf('%dmin', (int) round($this->shipCostConfig->getDurationSeconds($st) / 60));
            $choices[$st->value] = sprintf('%s (%s, cargo %d m³)', $st->value, implode(', ', $costParts), $this->shipCargoVolumeConfig->getCargoVolume($st))
                . $this->storageMarker([$planet], $resources);
        }
        $label = $io->choice('Ship Type', $choices);
        $enumValue = array_search($label, $choices, true);
        if ($enumValue === false) {
            $enumValue = $label;
        }
        $this->lastActionParams = [
            'planet_id' => (string) $planet->getId(),
            'ship_type' => (string) $enumValue,
        ];
        $this->attemptedCost = [[$planet], $this->shipCostConfig->getResourceCost(ShipType::from((string) $enumValue))];
        $ship = $this->dispatch(new BuildShipCommand($planet->getId(), ShipType::from((string) $enumValue)));
        $io->success(sprintf('Building Ship %s (%s) — finishedAt %s', $ship->getId(), $enumValue, $ship->getFinishedAt()?->format('H:i:s') ?? '—'));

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
        foreach (ProbeType::cases() as $pt) {
            $resources = $this->probeCostConfig->getResourceCost($pt);
            $costParts = [];
            foreach ($resources as $rType => $amount) {
                $costParts[] = sprintf('%d %s', $amount, $rType);
            }
            $costParts[] = sprintf('%dmin', (int) round($this->probeCostConfig->getDurationSeconds($pt) / 60));
            $choices[$pt->value] = sprintf('%s (%s)', $pt->value, implode(', ', $costParts))
                . $this->storageMarker([$planet], $resources);
        }
        $label = $io->choice('Probe Type', $choices);
        $enumValue = array_search($label, $choices, true);
        if ($enumValue === false) {
            $enumValue = $label;
        }
        $this->lastActionParams = [
            'planet_id' => (string) $planet->getId(),
            'probe_type' => (string) $enumValue,
        ];
        $this->attemptedCost = [[$planet], $this->probeCostConfig->getResourceCost(ProbeType::from((string) $enumValue))];
        $probe = $this->dispatch(new BuildProbeCommand($planet->getId(), ProbeType::from((string) $enumValue)));
        $io->success(sprintf('Building Probe %s (%s)', $probe->getId(), $enumValue));

        return true;
    }

    private function createFleet(SymfonyStyle $io, Player $player): bool
    {
        // Sammeln aller eligible Ships (ready, kein Fleet, gleicher Planet)
        $ships = [];
        foreach ($player->getPlanets() as $planet) {
            foreach ($this->shipRepository->findByPlanet($planet) as $ship) {
                if ($ship->getFleet() === null && $ship->isReady($this->clock->now())) {
                    $ships[] = $ship;
                }
            }
        }
        if ($ships === []) {
            $io->note('No eligible ships (need ready + no existing fleet).');

            return true;
        }

        $choices = [];
        foreach ($ships as $s) {
            $choices[$s->getId()->__toString()] = sprintf('%s (%s) on %s', $s->getId(), $s->getType()->value, $s->getPlanet()?->getId());
        }
        $selected = $io->choice('Ships (comma-separate values)', $choices, null);
        // Symfony-Choice gibt einen einzelnen Wert. Wir wrap to array für Multi-Ship-Fleet.
        $shipIds = [new \App\Ship\ValueObject\ShipId($selected)];

        $fleet = $this->dispatch(new CreateFleetCommand($player->getId(), $shipIds));
        $this->lastActionParams = [
            'fleet_id' => (string) $fleet->getId(),
            'ship_ids' => array_map(fn ($id) => (string) $id, $shipIds),
            'origin_planet_id' => (string) $fleet->getOriginPlanet()?->getId(),
        ];
        $io->success(sprintf('Fleet %s created at %s', $fleet->getId(), $fleet->getOriginPlanet()?->getId()));

        return true;
    }

    private function moveFleet(SymfonyStyle $io, Player $player): bool
    {
        $fleet = $this->chooseDockedFleet($io, $player);
        if ($fleet === null) {
            return true;
        }

        $allPlanets = $this->planetRepository->findAll();
        $choices = [];
        foreach ($allPlanets as $p) {
            $sys = $p->getSolarSystem();
            $choices[$p->getId()->__toString()] = sprintf('%s (%s)', $p->getId(), $sys?->getName() ?? '?');
        }
        // T-333: Halt am Rand eines Systems, von dort geht es weiter.
        $systems = [];
        foreach ($this->solarSystemRepository->findAll() as $system) {
            $systems[(string) $system->getId()] = $system->getId();
            $choices[(string) $system->getId()] = sprintf('rim of %s (no refuelling there)', $system->getName());
        }
        $targetId = $io->choice('Target Planet', $choices);
        $target = $systems[$targetId] ?? new \App\Planet\ValueObject\PlanetId($targetId);
        $this->lastActionParams = [
            'fleet_id' => (string) $fleet->getId(),
            isset($systems[$targetId]) ? 'target_rim_id' : 'target_planet_id' => $targetId,
        ];
        // T-307: Stopps, Dauer und Verbrauch vor dem Start. Wirft dieselben Ablehnungen wie der Start.
        [$chosen, $chosenStops] = $this->chooseRoute($io, $this->movement->suggestions($fleet->getId(), $target));
        $stops = $chosen->stops();
        // T-306: sonst nur Flug, Rückweg und Bergung
        $fullTank = $io->confirm('Tanks ganz füllen (für weitere Ziele ohne eigenen Planeten dazwischen)?', false);
        $this->lastActionParams['full_tank'] = $fullTank;
        if ($stops !== [] && !$io->confirm('Flug über die Zwischenstopps starten?', true)) {
            return true;
        }
        $fleet = $this->dispatch(new MoveFleetCommand($fleet->getId(), $target, $fullTank, $chosenStops));
        $io->success(sprintf(
            'Fleet %s moving — %s %s',
            $fleet->getId(),
            $stops === [] ? 'arrives' : 'first stopover reached',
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
    private function chooseRoute(SymfonyStyle $io, array $routes): array
    {
        $choices = [];
        $byName = [];
        foreach ($routes as $route) {
            $names = implode(', ', array_map(static fn (RouteName $name): string => $name->getLabel(), $route->names));
            if (count($routes) > 1) {
                $io->text(sprintf('<info>Route: %s</info>', $names));
            }
            $this->showRoute($io, $route);
            $key = $route->names[0]->value;
            $byName[$key] = $route;
            $choices[$key] = sprintf(
                '%s — %s, %s',
                $names,
                $this->durationLabel($route->seconds()),
                $route->stops() === [] ? 'no stopover' : sprintf('%d stopover%s', count($route->stops()), count($route->stops()) === 1 ? '' : 's'),
            );
        }
        if (count($routes) === 1) {
            return [$routes[0], null];
        }

        $route = $byName[$io->choice('Route', $choices, RouteName::FASTEST->value)];
        $stops = array_map(static fn (Planet $stop): \App\Planet\ValueObject\PlanetId => $stop->getId(), $route->stops());
        $this->lastActionParams['stops'] = $route->stopIds();

        return [$route, $stops];
    }

    private function showRoute(SymfonyStyle $io, FlightRoute $route): void
    {
        $stops = $route->stops();
        $io->text(sprintf(
            'Flight: %s, %s, uses %d water, food and oxygen each per ship.',
            $this->durationLabel($route->seconds()),
            self::ticks($route->ticks()),
            $route->supplies(),
        ) . $this->cargoLabel(' From the cargo of the transports for the whole fleet', $route->cargoUse)
            . $this->cargoLabel(' Cargo kept for the way home', $route->cargoHome));
        foreach ($route->segments() as $segment) {
            $io->text('  ' . $this->segmentLabel($segment));
        }
        if ($stops === []) {
            return;
        }
        $io->text(sprintf('Stopovers (%d): %s', count($stops), $this->planetList($stops)));
        foreach ($route->refuels as $refuel) {
            $io->text(sprintf(
                '  %s (%s, %s) refuels the fleet%s%s',
                $refuel->planet->getId(),
                $refuel->planet->getSolarSystem()?->getName() ?? '?',
                $refuel->planet->getType()->value,
                $this->cargoLabel('', $refuel->amounts),
                $refuel->isShort() ? ' Not enough stock today, the fleet waits there for more.' : '',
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
                    ? sprintf('%s (at %s, flies to the nearest own planet)', $fleet->getId(), $this->placeLabel($fleet->getOrigin()))
                    : sprintf('%s (to %s)', $fleet->getId(), $this->placeLabel($fleet->getDestination()));
            }
        }
        if ($choices === []) {
            $io->note('No flight with stopovers or at a rim to abort (colony ships: Abort Colony Flight).');

            return true;
        }

        $fleetId = $io->choice('Flight', $choices);
        $this->lastActionParams = ['fleet_id' => $fleetId];
        $fleet = $this->dispatch(new AbortFlightCommand($player->getId(), new \App\Fleet\ValueObject\FleetId($fleetId)));
        $io->success($fleet->isDocked()
            ? sprintf('Flight aborted — fleet stays at %s.', $fleet->getOriginPlanet()?->getId())
            : sprintf('Flight aborted — fleet reaches %s at %s.', $this->placeLabel($fleet->getTarget()), $fleet->getArrivedAt()?->format('Y-m-d H:i:s')));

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
            $parts[] = sprintf('%d %s', $amount, $resource);
        }

        return $parts === [] ? '' : sprintf('%s: %s.', $label, implode(', ', $parts));
    }

    /** T-333 */
    private function placeLabel(\App\Planet\Model\Planet|SolarSystem|null $place): string
    {
        return $place instanceof SolarSystem ? sprintf('rim of %s', $place->getName()) : (string) $place?->getId();
    }

    /** T-333 */
    private function segmentLabel(FlightSegment $segment): string
    {
        return sprintf(
            '%s: %s, %d water, food and oxygen each',
            match ($segment->kind) {
                FlightSegmentKind::IN_SYSTEM => 'in the system',
                FlightSegmentKind::TO_RIM => 'to the ' . $this->placeLabel($segment->to),
                FlightSegmentKind::JUMP => 'jump to the ' . $this->placeLabel($segment->to),
                FlightSegmentKind::TO_PLANET => 'from the rim to ' . $this->placeLabel($segment->to),
            },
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
        return implode(', ', array_map(static fn ($planet): string => (string) $planet->getId(), $planets));
    }

    /** T-307: Laufende Etappe oder Grund des Wartens. */
    private function routeLabel(\App\Fleet\Model\Fleet $fleet): string
    {
        // T-332
        return $this->legLabel($fleet) . ($fleet->isRouteChanged() ? ' — the chosen route was no longer possible, the fleet took another way' : '');
    }

    private function legLabel(\App\Fleet\Model\Fleet $fleet): string
    {
        $destination = $fleet->getRouteDestination();
        if ($destination === null) {
            return match (true) {
                $fleet->isAtRim() => sprintf(' — at the %s', $this->placeLabel($fleet->getOrigin())),
                $fleet->isInTransit() && $fleet->getTarget() instanceof SolarSystem => sprintf(' — to the %s', $this->placeLabel($fleet->getTarget())),
                default => '',
            };
        }
        if ($fleet->isWaitingAtStopover()) {
            return sprintf(
                ' — waiting at %s on the way to %s: %s',
                $fleet->getOriginPlanet()?->getId(),
                $this->placeLabel($destination),
                $this->refusal($this->routes->waitingCause($fleet)) ?? 'continues with the next tick',
            );
        }

        return sprintf(
            ' — leg %d/%d to %s, destination %s',
            $fleet->getRouteLeg(),
            $fleet->getRouteLegs(),
            $this->placeLabel($fleet->getTarget()),
            $this->placeLabel($destination),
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
        $io->success('Fleet disbanded.');

        return true;
    }

    private function loadCargo(SymfonyStyle $io, Player $player): bool
    {
        $ship = $this->chooseTransportShip($io, $player);
        if ($ship === null) {
            return true;
        }
        $resourceVal = $io->choice('Resource', array_map(fn ($c) => $c->value, ResourceType::cases()));
        $amount = (int) $io->ask('Amount', '100');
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
        $io->success(sprintf('Loaded %d %s into %s', $amount, $resourceVal, $ship->getId()));

        return true;
    }

    private function unloadCargo(SymfonyStyle $io, Player $player): bool
    {
        $ship = $this->chooseTransportShip($io, $player);
        if ($ship === null) {
            return true;
        }
        $contents = $ship->getCargo()->getResources();
        if ($contents === []) {
            $io->note('Cargo empty.');

            return true;
        }
        $landing = $ship->getPlanet()?->getCargoLanding($this->clock->now()) ?? new CargoLanding(true);
        if (!$landing->hasSpaceport) {
            $io->text(sprintf('No finished spaceport here: only %d%% of raw materials arrive, bars, components and debris stay on board.', CargoLanding::LANDED_PERCENT));
            foreach ($contents as $value => $onBoard) {
                $type = ResourceType::from($value);
                $io->text(sprintf('  %s: %d on board, %s', $value, $onBoard, $landing->accepts($type)
                    ? sprintf('%d would arrive', $landing->landed($type, $onBoard))
                    : 'cannot be unloaded'));
            }
        }
        $resourceVal = $io->choice('Resource', array_keys($contents));
        $amount = (int) $io->ask('Amount', (string) $contents[$resourceVal]);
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
        $landed = $landing->landed(ResourceType::from($resourceVal), $amount);
        $io->success(sprintf('Unloaded %d %s', $amount, $resourceVal)
            . ($landed === $amount ? '' : sprintf(': %d arrived, %d lost on entry (no spaceport)', $landed, $amount - $landed)));

        return true;
    }

    /** T-350: Fracht ins All, auch im Flug. */
    private function jettisonCargo(SymfonyStyle $io, Player $player): bool
    {
        $ships = [];
        $choices = [];
        foreach ($this->shipRepository->findOwnedBy($player) as $ship) {
            if (FleetSupplies::cargoAt($ship, $this->clock->now())->getResources() !== []) {
                $ships[(string) $ship->getId()] = $ship;
                $choices[(string) $ship->getId()] = sprintf('%s (%s)', ObjectLabel::ship($ship), $ship->getType()->value);
            }
        }
        if ($ships === []) {
            $io->note('Kein Schiff hat Fracht an Bord.');

            return true;
        }
        $ship = $ships[$io->choice('Ship', $choices)];
        $onBoard = FleetSupplies::cargoAt($ship, $this->clock->now())->getResources();
        $allowed = $this->jettisonCargoService->jettisonable($ship);
        foreach ($onBoard as $value => $amount) {
            $io->text(sprintf('  %s: %d on board, %d can be jettisoned', $value, $amount, $allowed[$value] ?? 0));
        }
        $resource = ResourceType::from($io->choice('Resource', array_keys($onBoard)));
        $amount = (int) filter_var((string) $io->ask('Amount', (string) ($allowed[$resource->value] ?? 0)), FILTER_VALIDATE_INT);
        $this->lastActionParams = ['ship_id' => (string) $ship->getId(), 'resources' => [$resource->value => $amount]];
        // Vor der Rückfrage: was abgelehnt wird, muss man nicht erst bestätigen.
        $this->jettisonCargoService->check($player->getId(), $ship->getId(), $resource, $amount);
        if (!$io->confirm(sprintf('%d %s unwiderruflich ins All abwerfen?', $amount, $resource->getLabel()), false)) {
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
            $io->note('Ship not docked at a planet with system.');

            return true;
        }
        $pois = $this->poiRepository->findBySolarSystem($sys);
        $fields = array_filter($pois, fn ($p) => $p instanceof \App\POI\Model\SalvageableField);
        if ($fields === []) {
            $io->note('No salvageable fields (asteroid/debris) in this system.');

            return true;
        }

        $choices = [];
        foreach ($fields as $f) {
            $kind = $f instanceof DebrisField ? 'debris' : 'asteroid';
            $choices[$f->getId()->__toString()] = sprintf('%s [%s] (contents %d)', $f->getId(), $kind, $f->getTotalAmount());
        }
        $poiIdStr = $io->choice('Salvage Target', $choices);

        /** @var \App\POI\Model\SalvageableField $field */
        $field = $this->poiRepository->find(new \App\POI\ValueObject\PoiId($poiIdStr));
        $resourceChoices = [];
        foreach ($field->getContents() as $resVal => $amount) {
            $resourceChoices[$resVal] = sprintf('%s (%d)', $resVal, $amount);
        }
        $resVal = $io->choice('Resource to extract', $resourceChoices);

        $this->lastActionParams = [
            'ship_id' => (string) $salvageShip->getId(),
            'poi_id' => $poiIdStr,
            'resource_type' => $resVal,
        ];
        $this->dispatch(new StartSalvageCommand(
            shipId: $salvageShip->getId(),
            poiId: new \App\POI\ValueObject\PoiId($poiIdStr),
            resourceType: ResourceType::from($resVal),
        ));
        $io->success(sprintf('Salvage started — %s extracts %s @ 50/min', $salvageShip->getId(), $resVal));

        return true;
    }

    private function stopSalvage(SymfonyStyle $io, Player $player): bool
    {
        $salvageShip = $this->chooseSalvageShip($io, $player, requireActive: true);
        if ($salvageShip === null) {
            return true;
        }
        $this->lastActionParams = ['ship_id' => (string) $salvageShip->getId()];
        $this->dispatch(new StopSalvageCommand($salvageShip->getId()));
        $io->success('Salvage stopped.');

        return true;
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
            $io->note('No ready Colony-Ships.');

            return true;
        }

        $shipChoices = [];
        foreach ($colonyShips as $s) {
            $shipChoices[$s->getId()->__toString()] = sprintf('%s (on %s)', $s->getId(), $s->getPlanet()?->getId());
        }
        $shipIdStr = $io->choice('Colony-Ship', $shipChoices);
        $shipId = new \App\Ship\ValueObject\ShipId($shipIdStr);

        $escortIds = $this->chooseEscorts($io, $this->shipRepository->find($shipId));

        // Unclaimed Planets
        $allPlanets = $this->planetRepository->findAll();
        $unclaimed = array_filter($allPlanets, fn ($p) => $p->getPlayer() === null);
        if ($unclaimed === []) {
            $io->note('No unclaimed planets in galaxy.');

            return true;
        }

        $targetChoices = [];
        $previews = [];
        foreach ($unclaimed as $p) {
            $preview = $previews[(string) $p->getId()] = $this->colonize->preview($shipId, $p->getId(), $escortIds);
            $targetChoices[$p->getId()->__toString()] = sprintf(
                '%s (%s, %s) — %s%s%s%s%s',
                $p->getId(),
                $p->getSolarSystem()?->getName() ?? '?',
                $p->getType()->value,
                $preview->durationSeconds === null
                    ? 'no flight'
                    : sprintf('flight %s, %s, uses %d water, food and oxygen each', $this->durationLabel($preview->durationSeconds), self::ticks($preview->ticks), $preview->supplies),
                $preview->segments === [] ? '' : sprintf(' (%s)', implode('; ', array_map($this->segmentLabel(...), $preview->segments))),
                $preview->stops === [] ? '' : sprintf(' via %s', $this->planetList($preview->stops)),
                $this->cargoLabel(', from the cargo of the transports', $preview->cargoUse),
                $preview->cause === null ? '' : sprintf(' [not possible: %s]', $this->refusals->for($preview->cause)),
            );
        }
        $targetIdStr = $io->choice('Target Planet', $targetChoices);

        $this->lastActionParams = [
            'ship_id' => $shipIdStr,
            'target_planet_id' => $targetIdStr,
            'escort_ids' => array_map(strval(...), $escortIds),
        ];
        $chosenStops = null;
        if ($previews[$targetIdStr]->stops !== []) {
            [, $chosenStops] = $this->chooseRoute($io, $this->colonize->suggestions($shipId, new \App\Planet\ValueObject\PlanetId($targetIdStr), $escortIds));
        }
        $fleet = $this->dispatch(new ColonizePlanetCommand(
            shipId: $shipId,
            targetPlanetId: new \App\Planet\ValueObject\PlanetId($targetIdStr),
            escortIds: $escortIds,
            stops: $chosenStops,
        ));
        $io->success(sprintf(
            'Colony ship on its way to %s — %s %s.',
            $targetIdStr,
            $fleet->isFlyingToStopover() ? 'first stopover reached' : 'the colony is founded on arrival at',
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
        $choices = ['none' => 'no escort'];
        foreach ($this->shipRepository->findByPlanet($colonyShip->getPlanet()) as $ship) {
            if ($ship->isTransport() && $ship->isReady($this->clock->now())) {
                $cargo = $ship->getCargo();
                $choices[(string) $ship->getId()] = sprintf(
                    '%s, cargo water %d, food %d, oxygen %d',
                    $ship->getType()->value,
                    ...array_map($cargo->getResource(...), \App\Ship\Model\Ship::TANK_RESOURCES),
                );
            }
        }
        if (count($choices) === 1) {
            return [];
        }

        $question = new ChoiceQuestion('Escorts, they feed the fleet from their cargo and stay at the colony (comma-separate values)', $choices, 'none');
        $question->setMultiselect(true);

        return array_map(
            static fn (string $id): \App\Ship\ValueObject\ShipId => new \App\Ship\ValueObject\ShipId($id),
            array_values(array_diff($io->askQuestion($question), ['none'])),
        );
    }

    private function abortColonyFlight(SymfonyStyle $io, Player $player): bool
    {
        $choices = [];
        foreach ($this->fleetRepository->findOutboundColonyFlights($player) as $fleet) {
            $choices[(string) $fleet->getId()] = sprintf(
                '%s (to %s, arrives %s)',
                $fleet->getId(),
                $fleet->getDestination()?->getId(),
                $fleet->isWaitingAtStopover() ? 'waiting' : $fleet->getArrivedAt()?->format('Y-m-d H:i:s'),
            );
        }
        if ($choices === []) {
            $io->note('No colony ship on its way to a planet.');

            return true;
        }

        $fleetId = $io->choice('Colony flight', $choices);
        $this->lastActionParams = ['fleet_id' => $fleetId];
        $fleet = $this->dispatch(new AbortColonyFlightCommand($player->getId(), new \App\Fleet\ValueObject\FleetId($fleetId)));
        $io->success($fleet->getColonyFlight() === null
            ? 'Colony ship returns with its load — stays at the stopover.'
            : sprintf('Colony ship returns with its load — back at %s.', $fleet->getArrivedAt()?->format('Y-m-d H:i:s')));

        return true;
    }

    /** T-293 */
    private function distanceLabel(Player $player, SolarSystem $system): string
    {
        foreach ($player->getPlanets() as $planet) {
            $home = $planet->isHomePlanet() ? $planet->getSolarSystem() : null;
            if ($home !== null) {
                return $home->getId()->equals($system->getId()) ? ' — home' : sprintf(' — %d step(s) from home', $home->stepsTo($system));
            }
        }

        return '';
    }

    private static function ticks(int $ticks): string
    {
        return sprintf($ticks === 1 ? '%d tick' : '%d ticks', $ticks);
    }

    private function tickForward(SymfonyStyle $io, Player $player): bool
    {
        $advanceChoice = $io->choice('Advance Clock by', ['+15min', '+1h', '+4h', '+1d', 'custom seconds']);
        $seconds = match ($advanceChoice) {
            '+15min' => 900,
            '+1h' => 3600,
            '+4h' => 14400,
            '+1d' => 86400,
            'custom seconds' => (int) $io->ask('Seconds', '900'),
            default => 0,
        };
        $result = $this->timeAdvance->advance($player->getId(), $seconds);

        $this->lastActionParams = [
            'advance_seconds' => $seconds,
            'ticks_processed' => $result->ticksProcessed,
            'ticks_pending' => $result->ticksPending,
            'fleets_arrived' => $result->fleetsArrived,
            'salvages_processed' => $result->salvagesProcessed,
            'systems_discovered' => $result->systemsDiscovered,
            'research_completed' => $result->researchCompleted,
            'crew_trained' => $result->crewTrained,
        ];

        $io->success(sprintf(
            'Tick advanced by %ds — Clock: %s | Ticks: %d | Fleets arrived: %d | Salvages: %d | Discovered: %d | Research-done: %d | Crew-trained: %d',
            $seconds,
            $result->now->format('Y-m-d H:i:s'),
            $result->ticksProcessed,
            $result->fleetsArrived,
            $result->salvagesProcessed,
            $result->systemsDiscovered,
            $result->researchCompleted,
            $result->crewTrained,
        ));
        if ($result->ticksPending > 0) {
            $io->warning(sprintf('Es stehen noch %d Ticks aus. Der Hintergrundlauf oder das nächste Vorspulen holt sie nach.', $result->ticksPending));
        }
        foreach ($this->statusService->getStatus($player->getId())->planets as $planet) {
            $this->showSupplyWarnings($io, $planet, sprintf(' (Planet %s in %s)', $planet->id, $planet->systemName ?? '<no-system>'));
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
                $io->text(sprintf('  <fg=red>WARNUNG %s%s: Die fertigen Versorger reichen nicht für die HUB-Grenze.</>', $good, $where));
            }
        }
    }

    /** T-303: Vorgemerkte Forschungen und warum die erste wartet. */
    private function showResearchQueue(SymfonyStyle $io, Player $player): void
    {
        foreach ($this->researchQueue->list($player) as $i => $item) {
            if ($i === 0) {
                $io->text('Vorgemerkte Forschung:');
            }
            $io->text(sprintf(
                '  %d. %s L%d%s',
                $i + 1,
                $item->nodeSlug,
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
            $choices[$i + 1] = sprintf('%s L%d (id=%s)', $item->nodeSlug, $item->targetLevel, $item->id);
        }
        $item = $items[array_search($io->choice('Vormerkung entfernen', $choices), $choices, true) - 1];

        $this->lastActionParams = ['node_slug' => $item->nodeSlug, 'entry_id' => (string) $item->id];
        $this->dispatch(new RemoveQueuedResearchCommand($player->getId(), $item->id));
        $io->success(sprintf('Vormerkung entfernt: %s', $item->nodeSlug));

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
                'Aktiv: <info>%s</info> Level %d → finished_at %s (in %ds)',
                $active->getNodeSlug(),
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
                $io->text(sprintf('  %s — Level %d', $r->getNodeSlug(), $r->getLevel()));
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
            $primaryChoices[$key] = sprintf(
                '%s [%s] (Lab L%d)',
                substr((string) $entry['planet']->getId(), 0, 8),
                $entry['planet']->getType()->value,
                $entry['labLevel'],
            );
        }
        $primaryKey = $io->choice('Primary Research-Lab', $primaryChoices, array_key_first($primaryChoices));
        $primaryKeyResolved = array_search($primaryKey, $primaryChoices, true);
        if ($primaryKeyResolved !== false) {
            $primaryKey = $primaryKeyResolved;
        }
        $primaryEntry = null;
        foreach ($labs as $entry) {
            if ((string) $entry['planet']->getId() === $primaryKey) {
                $primaryEntry = $entry;
                break;
            }
        }
        if ($primaryEntry === null) {
            $io->error('Primary-Lab-Auswahl konnte nicht aufgelöst werden.');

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
                $key = (string) $entry['planet']->getId();
                $boosterChoices[$key] = sprintf(
                '%s [%s] (Lab L%d)',
                substr((string) $entry['planet']->getId(), 0, 8),
                $entry['planet']->getType()->value,
                $entry['labLevel'],
            );
            }
            $question = new ChoiceQuestion(
                'Booster-Labs (Komma-getrennt, leer = keine)',
                $boosterChoices,
                '',
            );
            $question->setMultiselect(true);
            $question->setValidator(static fn ($v) => $v ?? '');
            $selected = $io->askQuestion($question);
            if (is_array($selected)) {
                foreach ($selected as $sel) {
                    if ($sel === '' || $sel === null) {
                        continue;
                    }
                    $matchedKey = array_search($sel, $boosterChoices, true);
                    if ($matchedKey === false) {
                        continue;
                    }
                    $boosterKey = (string) $matchedKey;
                    foreach ($remainingLabs as $entry) {
                        if ((string) $entry['planet']->getId() === $boosterKey) {
                            $boosterIds[] = $entry['planet']->getId();
                            $boosterLvls[] = $entry['labLevel'];
                            break;
                        }
                    }
                }
            }
        }

        $effectiveLab = $this->researchTree->computeEffectiveLabLevel($primaryLvl, $boosterLvls);
        $io->text(sprintf(
            'Primary L%d + %d Booster → effective Lab-Level <info>%.3f</info>',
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
                $choices[$node->slug] = sprintf('%s [MAX %d]', $node->slug, $node->maxLevel);
                continue;
            }
            $targetLevel = $currentLevel + 1;
            $cost = $this->researchDurationConfig->resourceCost($node, $targetLevel, $primaryLvl, $boosterLvls);
            $duration = $this->researchDurationConfig->durationSeconds($node, $targetLevel, $effectiveLab);
            $costParts = [];
            foreach ($cost as $resVal => $amount) {
                $costParts[] = sprintf('%d %s', $amount, $resVal);
            }
            $costParts[] = sprintf('%dmin', (int) round($duration / 60));
            $costs[$node->slug] = $cost;
            $choices[$node->slug] = sprintf('%s L%d (%s)', $node->slug, $targetLevel, implode(', ', $costParts))
                . $this->storageMarker($planets, $cost);
        }
        if ($choices === []) {
            $io->note('Keine Nodes im Tree verfügbar.');

            return true;
        }

        $label = $io->choice($queue ? 'Forschung vormerken' : 'Forschung starten', $choices);
        $slug = array_search($label, $choices, true);
        if ($slug === false) {
            $slug = $label;
        }

        $this->lastActionParams = [
            'node_slug' => $slug,
            'primary_planet_id' => (string) $primaryPlanetId,
            'booster_planet_ids' => array_map(static fn ($id) => (string) $id, $boosterIds),
        ];

        if ($queue) {
            $started = $this->dispatch(new QueueResearchCommand($player->getId(), (string) $slug, $primaryPlanetId, $boosterIds));
            $io->success($started === null
                ? sprintf('Forschung vorgemerkt: %s', $slug)
                : sprintf('Forschung gestartet: %s', $started->getNodeSlug()));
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
        $io->success(sprintf('Forschung gestartet: %s', $slug));

        return true;
    }

    private function trainCaptain(SymfonyStyle $io, Player $player): bool
    {
        $io->section('Captain-Training starten (Akademie)');

        $crewList = $this->crewRepository->findByPlayer($player);
        $aliveCount = 0;
        foreach ($crewList as $c) {
            if ($c->getStatus() !== \App\Crew\ValueObject\CrewStatus::DEAD) {
                ++$aliveCount;
            }
        }
        $cap = $player->getCrewCap($this->clock->now());
        $io->text(sprintf('Crew: <info>%d/%d</info>', $aliveCount, $cap));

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
            'Training gestartet: %s — fertig %s',
            $crew->getId(),
            $crew->getTrainingFinishedAt()->format('Y-m-d H:i:s'),
        ));

        return true;
    }

    private function assignCaptain(SymfonyStyle $io, Player $player): bool
    {
        $io->section('Captain assignen');

        $idleCrew = array_values(array_filter(
            $this->crewRepository->findIdleByPlayer($player),
            fn ($c) => $c->getType() === \App\Crew\ValueObject\CrewType::CAPTAIN,
        ));
        if ($idleCrew === []) {
            $io->warning('Kein IDLE-Captain verfügbar.');
            return true;
        }
        $ships = [];
        foreach ($player->getPlanets() as $planet) {
            foreach ($planet->getResources() as $_) {
                // nutze nicht resources, sondern ships — siehe unten
            }
        }
        $ships = $this->collectPlayerShips($player);
        if ($ships === []) {
            $io->warning('Kein eigenes Schiff verfügbar.');
            return true;
        }

        $crewChoices = [];
        foreach ($idleCrew as $c) {
            $crewChoices[(string) $c->getId()] = sprintf('%s L%d', substr((string) $c->getId(), 0, 8), $c->getLevel());
        }
        $crewKey = $io->choice('Captain', $crewChoices);
        $crewResolved = array_search($crewKey, $crewChoices, true);
        $crewId = (string) ($crewResolved !== false ? $crewResolved : $crewKey);

        $shipChoices = [];
        foreach ($ships as $s) {
            $shipChoices[(string) $s->getId()] = sprintf(
                '%s [%s]',
                substr((string) $s->getId(), 0, 8),
                $s->getType()->value,
            );
        }
        $shipKey = $io->choice('Schiff', $shipChoices);
        $shipResolved = array_search($shipKey, $shipChoices, true);
        $shipId = (string) ($shipResolved !== false ? $shipResolved : $shipKey);

        $this->dispatch(new \App\Crew\Command\AssignCrewCommand(
            new \App\Crew\ValueObject\CrewId($crewId),
            new \App\Ship\ValueObject\ShipId($shipId),
        ));
        $io->success('Captain assigned.');

        return true;
    }

    private function boostCaptain(SymfonyStyle $io, Player $player): bool
    {
        $io->section('Captain-Boost (500 IRON_BAR + 100 CHIP → +500 XP, 24h Cooldown)');

        $crewList = $this->crewRepository->findByPlayer($player);
        $eligible = array_values(array_filter(
            $crewList,
            fn ($c) => $c->getType() === \App\Crew\ValueObject\CrewType::CAPTAIN
                   && $c->getStatus() !== \App\Crew\ValueObject\CrewStatus::DEAD
                   && $c->getStatus() !== \App\Crew\ValueObject\CrewStatus::TRAINING,
        ));
        if ($eligible === []) {
            $io->warning('Keine boost-fähige Crew (IDLE/ASSIGNED required).');
            return true;
        }

        $choices = [];
        foreach ($eligible as $c) {
            $choices[(string) $c->getId()] = sprintf(
                '%s L%d xp=%d [%s]',
                substr((string) $c->getId(), 0, 8),
                $c->getLevel(),
                $c->getXp(),
                $c->getStatus()->value,
            );
        }
        $key = $io->choice('Captain boosten', $choices);
        $resolved = array_search($key, $choices, true);
        $crewId = (string) ($resolved !== false ? $resolved : $key);

        $this->dispatch(new \App\Crew\Command\BoostCrewCommand(
            new \App\Crew\ValueObject\CrewId($crewId),
        ));
        $io->success('Boost angewendet: +500 XP, 24h Cooldown.');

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

    private function setBackground(SymfonyStyle $io, Player $player): bool
    {
        $io->section('Player-Background wählen (PERMANENT)');

        $current = $player->getBackground();
        if ($current !== null) {
            $io->warning(sprintf(
                'Background ist bereits gesetzt: %s (%s). Re-Spec ist nicht möglich.',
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
        $io->note('Hinweis: Effekte (T-122b) noch nicht aktiv — diese Foundation speichert nur die Wahl.');
        $label = $io->choice('Background', $choices);

        $slug = array_search($label, $choices, true);
        if ($slug === false) {
            $slug = $label;
        }
        $background = \App\Player\ValueObject\PlayerBackground::from((string) $slug);

        if (!$io->confirm(sprintf('PERMANENT setzen: %s?', $background->getDisplayName()), false)) {
            $this->lastActionParams = ['confirmed' => false, 'background' => $background->value];

            return true;
        }

        $this->dispatch(new \App\Player\Command\SetPlayerBackgroundCommand(
            $player->getId(),
            $background,
        ));
        $this->lastActionParams = ['confirmed' => true, 'background' => $background->value];
        $io->success(sprintf('Background gesetzt: %s', $background->getDisplayName()));

        return true;
    }

    private function resetSession(SymfonyStyle $io, Player $player): bool
    {
        if (!$io->confirm('Wirklich alles löschen und frischen Player anlegen?', false)) {
            $this->lastActionParams = ['confirmed' => false];

            return true;
        }
        $backup = $this->logger->backupOnReset();
        if ($backup !== null) {
            $io->text(sprintf('Previous demo-log backed up to %s', basename($backup)));
        }
        $newPlayer = $this->demoSession->reset();
        // T-169: signalisiere Main-Loop, dass der referenzierte $player ungültig
        // ist und durch den frisch erzeugten ersetzt werden muss.
        $this->pendingPlayerSwap = $newPlayer;
        $this->lastActionParams = [
            'confirmed' => true,
            'new_player_id' => (string) $newPlayer->getId(),
        ];

        $io->success(sprintf('Demo state reset. Neuer Player %s.', $newPlayer->getId()));

        return true;
    }

    private function choosePlayerPlanet(SymfonyStyle $io, Player $player): ?\App\Planet\Model\Planet
    {
        $planets = $player->getPlanets()->toArray();
        if ($planets === []) {
            $io->note('No planets — reset demo.');

            return null;
        }
        if (count($planets) === 1) {
            return $planets[0];
        }
        $choices = [];
        foreach ($planets as $p) {
            $choices[$p->getId()->__toString()] = sprintf('%s (%s)', $p->getId(), $p->getSolarSystem()?->getName() ?? '?');
        }
        $idStr = $io->choice('Planet', $choices);

        return $this->planetRepository->find(new \App\Planet\ValueObject\PlanetId($idStr));
    }

    private function chooseDockedFleet(SymfonyStyle $io, Player $player): ?\App\Fleet\Model\Fleet
    {
        $fleets = array_filter(
            $this->fleetRepository->findAll(),
            fn ($f) => $f->getPlayer()->getId()->equals($player->getId()) && $f->getStatus() === FleetStatus::DOCKED,
        );
        if ($fleets === []) {
            $io->note('No docked fleets.');

            return null;
        }
        $choices = [];
        foreach ($fleets as $f) {
            $choices[$f->getId()->__toString()] = sprintf('%s (ships=%d)', $f->getId(), $f->getShips()->count());
        }
        $idStr = $io->choice('Fleet', $choices);

        return $this->fleetRepository->find(new \App\Fleet\ValueObject\FleetId($idStr));
    }

    private function chooseTransportShip(SymfonyStyle $io, Player $player): ?\App\Ship\Model\Ship
    {
        $ships = [];
        foreach ($player->getPlanets() as $planet) {
            foreach ($this->shipRepository->findByPlanet($planet) as $ship) {
                if ($ship->getType()->isTransport() && $ship->isReady($this->clock->now())) {
                    $ships[] = $ship;
                }
            }
        }
        if ($ships === []) {
            $io->note('No ready transport ships.');

            return null;
        }
        $choices = [];
        foreach ($ships as $s) {
            $choices[$s->getId()->__toString()] = sprintf('%s (%s, cargo %d/%d m³)', $s->getId(), $s->getType()->value, $s->getCargoVolumeUsed(), $s->getCargoVolumeCapacity());
        }
        $idStr = $io->choice('Transport Ship', $choices);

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
            $io->note($requireActive ? 'No actively salvaging ships.' : 'No ready salvage ships.');

            return null;
        }
        $choices = [];
        foreach ($ships as $s) {
            $extra = $s->isSalvaging() ? ' [active]' : '';
            $choices[$s->getId()->__toString()] = sprintf('%s%s', $s->getId(), $extra);
        }
        $idStr = $io->choice('Salvage Ship', $choices);

        return $this->shipRepository->find(new \App\Ship\ValueObject\ShipId($idStr));
    }
}
