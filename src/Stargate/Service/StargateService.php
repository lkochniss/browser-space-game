<?php

declare(strict_types=1);

namespace App\Stargate\Service;

use App\Planet\Service\PlayerPlanetCapCalculator;
use App\Player\Exception\PlayerNotFoundException;
use App\Player\Model\Player;
use App\Player\Repository\PlayerRepository;
use App\Player\ValueObject\PlayerId;
use App\Stargate\Exception\StargateRefusedException;
use App\Stargate\Model\Stargate;
use App\Stargate\Repository\StargateRepository;
use App\Stargate\ValueObject\StargateId;
use App\Stargate\ValueObject\StargateRefusal;
use Doctrine\ORM\EntityManagerInterface;

/** T-279: Stufen des Sternentors beginnen, pausieren und fortsetzen. */
readonly class StargateService
{
    public function __construct(
        private EntityManagerInterface $em,
        private PlayerRepository $players,
        private StargateRepository $stargates,
        private StargateStageConfig $stages,
        private PlayerPlanetCapCalculator $planets,
    ) {
    }

    /** @throws StargateRefusedException */
    public function start(PlayerId $playerId, int $stage): Stargate
    {
        $player = $this->player($playerId);
        $blocker = $this->findBlocker($player, $stage);
        if ($blocker !== null) {
            throw $blocker;
        }

        $gate = $this->stargates->findByPlayer($player);
        if ($gate === null) {
            $gate = new Stargate(StargateId::generate(), $player);
            $this->em->persist($gate);
        }
        $gate->startNextStage();
        $this->em->flush();

        return $gate;
    }

    /**
     * Schon pausiert oder schon fortgesetzt ändert nichts.
     *
     * @throws StargateRefusedException
     */
    public function setPaused(PlayerId $playerId, bool $paused): Stargate
    {
        $gate = $this->stargates->findByPlayer($this->player($playerId));
        if ($gate?->getRunningStage() === null) {
            throw new StargateRefusedException(StargateRefusal::NOTHING_STARTED);
        }
        $gate->setPaused($paused);
        $this->em->flush();

        return $gate;
    }

    /** Warum sich diese Stufe gerade nicht beginnen lässt, mit denselben Prüfungen wie das Beginnen. Ändert nichts. */
    public function findBlocker(Player $player, int $number): ?StargateRefusedException
    {
        $stage = $this->stages->find($number);
        if ($stage === null) {
            return new StargateRefusedException(StargateRefusal::UNKNOWN_STAGE, $number);
        }

        $gate = $this->stargates->findByPlayer($player);
        $completed = $gate?->getCompletedStages() ?? 0;
        $planets = $this->planets->currentUsage($player);
        $refusal = match (true) {
            $number <= $completed => StargateRefusal::ALREADY_DONE,
            $number === $gate?->getRunningStage() => StargateRefusal::ALREADY_STARTED,
            $number > $completed + 1 => StargateRefusal::PREVIOUS_STAGE_OPEN,
            $planets < $stage->requiredPlanets => StargateRefusal::NOT_ENOUGH_PLANETS,
            default => null,
        };

        return $refusal === null ? null : new StargateRefusedException($refusal, $number, $stage->requiredPlanets, $planets);
    }

    private function player(PlayerId $playerId): Player
    {
        return $this->players->find($playerId) ?? throw new PlayerNotFoundException($playerId);
    }
}
