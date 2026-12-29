<?php

declare(strict_types=1);

namespace App\Governor\Service;

use App\Governor\Exception\GovernorTaskRefusedException;
use App\Governor\Model\GovernorPost;
use App\Governor\ValueObject\GovernorTask;
use App\Governor\ValueObject\GovernorTaskRefusal;
use App\Crew\ValueObject\CrewId;
use App\Planet\Exception\PlanetNotFoundException;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Player\ValueObject\PlayerId;
use App\Resource\ValueObject\ResourceCategory;
use App\Resource\ValueObject\ResourceType;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\Service\EndTradeRouteService;
use Doctrine\ORM\EntityManagerInterface;
use Ramsey\Uuid\Uuid;

/** T-349: Aufgaben von Gouverneuren anlegen, ändern und löschen. Eine je Gouverneur. Die Route legt er im nächsten Tick selbst an. */
readonly class GovernorTaskService
{
    public function __construct(
        private EntityManagerInterface $em,
        private GovernorPostService $posts,
        private PlanetRepository $planets,
        private TradeRouteRepository $routes,
        private EndTradeRouteService $ending,
    ) {
    }

    /** Bleiben Rohstoff und Ziel, ändert sich nur die Menge und die Route fährt weiter. */
    public function set(PlayerId $playerId, CrewId $governorId, PlanetId $targetId, ResourceType $resource, int $perDay): GovernorPost
    {
        $post = $this->posts->postOf($playerId, $governorId);
        $target = $this->planets->find($targetId);
        if ($target?->getPlayer()?->getId()->equals($playerId) !== true) {
            throw new PlanetNotFoundException($targetId);
        }
        $refusal = match (true) {
            $target === $post->getPlanet() => GovernorTaskRefusal::SAME_PLANET,
            !self::isProducible($resource) => GovernorTaskRefusal::NOT_PRODUCIBLE,
            $perDay < GovernorTask::MIN_PER_DAY || $perDay > GovernorTask::MAX_PER_DAY => GovernorTaskRefusal::INVALID_AMOUNT,
            default => null,
        };
        if ($refusal !== null) {
            throw new GovernorTaskRefusedException($refusal);
        }

        $old = $post->getTask();
        $isSame = $old !== null && $old->resource === $resource && $old->targetPlanetId === (string) $target->getId();
        $task = new GovernorTask($isSame ? $old->id : Uuid::uuid4()->toString(), $resource, (string) $target->getId(), $perDay);
        $post->setTask($task);
        $isCovered = false;
        foreach ($this->routes->findOpenDailyFrom($post->getPlanet()) as $route) {
            // Auch eine auslaufende Route oder die eines Vorgängers fährt weiter, wenn sie passt.
            if (!$isCovered && $route->getTargetPlanet() === $target && $route->getOutboundGoods()[0]->resource === $resource) {
                $route->setDailyAmount($perDay);
                $isCovered = true;
            } else {
                $this->ending->phaseOut($route);
            }
        }
        $this->em->flush();

        return $post;
    }

    public function clear(PlayerId $playerId, CrewId $governorId): GovernorPost
    {
        $post = $this->posts->postOf($playerId, $governorId);
        if ($post->getTask() !== null) {
            $post->setTask(null);
            foreach ($this->routes->findOpenDailyFrom($post->getPlanet()) as $route) {
                $this->ending->phaseOut($route);
            }
            $this->em->flush();
        }

        return $post;
    }

    public static function isProducible(ResourceType $resource): bool
    {
        return in_array($resource->getCategory(), [ResourceCategory::RENEWABLE, ResourceCategory::FINITE, ResourceCategory::REFINED], true);
    }
}
