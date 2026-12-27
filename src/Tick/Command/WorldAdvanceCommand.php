<?php

declare(strict_types=1);

namespace App\Tick\Command;

use App\Common\Interface\ClockInterface;
use App\Common\Service\DiscardChanges;
use App\Player\Repository\PlayerRepository;
use App\Resource\Service\StockLedger;
use App\Tick\Service\WorldTickService;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * T-044: Bucht fällige Welt-Ticks, auch wenn niemand spielt. Stellt die Weltuhr nicht vor.
 */
#[AsCommand(
    name: 'app:world:advance',
    description: 'Bucht alle fälligen Welt-Ticks bis jetzt, mit --loop als Dauerläufer.',
)]
final class WorldAdvanceCommand extends Command
{
    /** Ticks am Stück beim Nachholen. Danach bekommen Web und Konsole eine Lücke für ihre Aktion. */
    public const TICKS_PER_BATCH = 48;

    /** Länger als die längste Wartezeit (100 ms), nach der SQLite eine Sperre erneut versucht. */
    private const GAP_MICROSECONDS = 150_000;

    public function __construct(
        private readonly ClockInterface $clock,
        private readonly WorldTickService $worldTicks,
        private readonly PlayerRepository $players,
        private readonly StockLedger $stock,
        private readonly DiscardChanges $discardChanges,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('loop', null, InputOption::VALUE_REQUIRED, 'Läuft weiter, mit so vielen Sekunden Pause zwischen zwei Durchläufen');
        $this->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Mit --loop: endet nach so vielen Durchläufen');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $pause = $this->positive($input, 'loop');
        $limit = $this->positive($input, 'limit');
        if ($pause === null) {
            if ($limit !== null) {
                throw new InvalidOptionException('--limit gibt es nur mit --loop.');
            }
            $this->catchUp($output, quiet: false);

            return Command::SUCCESS;
        }

        $output->writeln(sprintf('Hintergrundlauf gestartet, alle %d s.', $pause));
        for ($run = 1; ; ++$run) {
            try {
                $this->catchUp($output, quiet: true);
            } catch (Throwable $e) {
                $this->logger->error(sprintf(
                    'Hintergrundlauf: Durchlauf fehlgeschlagen, nächster Versuch in %d s: %s: %s',
                    $pause,
                    $e::class,
                    $e->getMessage(),
                ), ['exception' => $e]);
                $this->discardChanges->__invoke();
                $this->stock->reset();
            }
            if ($run === $limit) {
                return Command::SUCCESS;
            }
            sleep($pause);
        }
    }

    private function catchUp(OutputInterface $output, bool $quiet): void
    {
        if (!$this->hasPlayers()) {
            if (!$quiet) {
                $output->writeln('Kein Spielstand, nichts zu tun.');
            }

            return;
        }

        $ticks = 0;
        do {
            $result = $this->worldTicks->advanceTo($this->clock->now(), maxTicks: self::TICKS_PER_BATCH);
            // Niemand holt hier Verlust-Hinweise ab, im Dauerläufer sammelten sie sich endlos.
            $this->stock->reset();
            $ticks += $result->ticksProcessed;
            if ($result->ticksPending > 0) {
                usleep(self::GAP_MICROSECONDS);
            }
        } while ($result->ticksPending > 0);

        if ($ticks > 0 || !$quiet) {
            $output->writeln(sprintf('Spielzeit %s: %d Ticks gebucht.', $result->now->format('Y-m-d H:i:s'), $ticks));
        }
    }

    private function hasPlayers(): bool
    {
        try {
            return $this->players->count([]) > 0;
        } catch (TableNotFoundException) {
            return false;
        }
    }

    private function positive(InputInterface $input, string $option): ?int
    {
        $value = $input->getOption($option);
        if ($value === null) {
            return null;
        }
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $number === false
            ? throw new InvalidOptionException(sprintf('--%s braucht eine ganze Zahl ab 1.', $option))
            : $number;
    }
}
