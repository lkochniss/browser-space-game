<?php

declare(strict_types=1);

namespace App\Trade\Model;

use App\Common\Doctrine\Type\TradeRouteIdType;
use App\Fleet\Model\Fleet;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Tick\ValueObject\TickLength;
use App\Trade\Repository\TradeRouteRepository;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\TradeRouteId;
use App\Trade\ValueObject\TradeRouteLeg;
use App\Trade\ValueObject\TradeRoutePauseReason;
use App\Trade\ValueObject\TradeRouteStatus;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use LogicException;

/**
 * T-110 TradeRoute: bindet ein Schiff an eine Auto-Transport-Schleife
 * zwischen zwei eigenen Planeten. Fixed-Route loopt source→target→source
 * und füllt beide Enden mit bis zu drei Waren je Richtung auf (T-341);
 * Single-Trip liefert eine feste Menge und endet danach.
 *
 * `currentLeg` ist der State-Machine-Marker für `TradeRouteProcessor`.
 */
#[ORM\Entity(repositoryClass: TradeRouteRepository::class)]
#[ORM\Table(name: 'trade_routes')]
class TradeRoute
{
    /** T-353: So lange wartet eine Route höchstens auf eine lohnende Ladung. */
    public const DAILY_TRIP_TICKS = 96;

    /** @var list<array{resource: string, target: int, reserve: int}> T-341: siehe `RouteGood` */
    #[ORM\Column(name: 'outbound_goods', type: 'json')]
    private array $outboundGoods = [];

    /** @var list<array{resource: string, target: int, reserve: int}> */
    #[ORM\Column(name: 'return_goods', type: 'json')]
    private array $returnGoods = [];

    #[ORM\Column(name: 'status', type: 'string', length: 16, enumType: TradeRouteStatus::class)]
    private TradeRouteStatus $status = TradeRouteStatus::ACTIVE;

    #[ORM\Column(name: 'current_leg', type: 'string', length: 32, enumType: TradeRouteLeg::class)]
    private TradeRouteLeg $currentLeg = TradeRouteLeg::AT_SOURCE;

    #[ORM\Column(name: 'last_trip_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $lastTripAt = null;

    #[ORM\Column(name: 'trip_counter', type: 'integer', options: ['default' => 0])]
    private int $tripCounter = 0;

    /** T-312: Fortgesetzt, die Flotte muss noch zum Ziel der laufenden Etappe geschickt werden. */
    #[ORM\Column(name: 'resend_fleet', type: 'boolean', options: ['default' => false])]
    private bool $resendFleet = false;

    /** T-240: Die Art der Route. Der Status allein verliert sie beim Pausieren. */
    #[ORM\Column(name: 'single_trip', type: 'boolean', options: ['default' => false])]
    private bool $singleTrip = false;

    /** T-290: NULL, solange die Route nicht pausiert, und bei Pausen von vorher. */
    #[ORM\Column(name: 'pause_reason', type: 'string', length: 32, enumType: TradeRoutePauseReason::class, nullable: true)]
    private ?TradeRoutePauseReason $pauseReason = null;

    /** T-290: Die Hinfracht dieser Runde ist abgeladen und gezählt, die Route wartet am Ziel nur noch auf Rückfracht oder Vorrat. */
    #[ORM\Column(name: 'outbound_delivered', type: 'boolean', options: ['default' => false])]
    private bool $outboundDelivered = false;

    /** T-353: Letzter Abflug von der Quelle. NULL: noch keiner, auch bei Routen von vorher. */
    #[ORM\Column(name: 'last_departure_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $lastDepartureAt = null;

    /**
     * T-349: NULL, außer bei Routen mit Tagesmenge: dort ist die Zielmenge der einzigen Ware die Menge je Tag, die am Ziel ankommen soll,
     * egal was dort liegt. Gezählt wird, was landet, am letzten Liefertag und am Tag davor. `aboard` ist, was diese Fahrt noch abladen darf:
     * mehr kann an Bord sein, wenn es an der Quelle nicht von Bord ging. Es fehlt vor dem ersten Abflug.
     *
     * @var array{day: int, landed: int, before: int, aboard?: int}|null
     */
    #[ORM\Column(name: 'daily', type: 'json', nullable: true)]
    private ?array $daily = null;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: TradeRouteIdType::NAME)]
        private TradeRouteId $id,

        #[ORM\ManyToOne(targetEntity: Player::class)]
        #[ORM\JoinColumn(name: 'owner_id', referencedColumnName: 'id', nullable: false)]
        private Player $owner,

        #[ORM\ManyToOne(targetEntity: Planet::class)]
        #[ORM\JoinColumn(name: 'source_planet_id', referencedColumnName: 'id', nullable: false)]
        private Planet $sourcePlanet,

        #[ORM\ManyToOne(targetEntity: Planet::class)]
        #[ORM\JoinColumn(name: 'target_planet_id', referencedColumnName: 'id', nullable: false)]
        private Planet $targetPlanet,

        #[ORM\ManyToOne(targetEntity: Ship::class)]
        #[ORM\JoinColumn(name: 'bound_ship_id', referencedColumnName: 'id', nullable: false)]
        private Ship $boundShip,
    ) {
    }

    /**
     * @param list<RouteGood> $outbound
     * @param list<RouteGood> $return
     */
    public static function createFixed(
        TradeRouteId $id,
        Player $owner,
        Planet $source,
        Planet $target,
        Ship $ship,
        array $outbound,
        array $return = [],
    ): self {
        $route = new self($id, $owner, $source, $target, $ship);
        $route->outboundGoods = self::store($outbound);
        $route->returnGoods = self::store($return);

        return $route;
    }

    /** T-349: Bringt je Spieltag höchstens `$good->target` ans Ziel. */
    public static function createDaily(TradeRouteId $id, Player $owner, Planet $source, Planet $target, Ship $ship, RouteGood $good): self
    {
        $route = self::createFixed($id, $owner, $source, $target, $ship, [$good]);
        $route->daily = ['day' => 0, 'landed' => 0, 'before' => 0];

        return $route;
    }

    public static function createSingleTrip(
        TradeRouteId $id,
        Player $owner,
        Planet $source,
        Planet $target,
        Ship $ship,
        ResourceType $resource,
        int $qty,
    ): self {
        $route = new self($id, $owner, $source, $target, $ship);
        $route->outboundGoods = self::store([new RouteGood($resource, $qty, 0)]);
        $route->status = TradeRouteStatus::SINGLE_TRIP;
        $route->singleTrip = true;

        return $route;
    }

    /**
     * @param list<RouteGood> $goods
     *
     * @return list<array{resource: string, target: int, reserve: int}>
     */
    private static function store(array $goods): array
    {
        return array_map(static fn (RouteGood $good): array => $good->toArray(), $goods);
    }

    public function getId(): TradeRouteId
    {
        return $this->id;
    }

    public function getOwner(): Player
    {
        return $this->owner;
    }

    public function getSourcePlanet(): Planet
    {
        return $this->sourcePlanet;
    }

    public function getTargetPlanet(): Planet
    {
        return $this->targetPlanet;
    }

    public function getBoundShip(): Ship
    {
        return $this->boundShip;
    }

    /** @return list<RouteGood> */
    public function getOutboundGoods(): array
    {
        return array_map(RouteGood::fromArray(...), $this->outboundGoods);
    }

    /** @return list<RouteGood> */
    public function getReturnGoods(): array
    {
        return array_map(RouteGood::fromArray(...), $this->returnGoods);
    }

    /** T-240: Liefert einmal ihre feste Menge. Bleibt beim Pausieren erhalten. */
    public function isSingleTrip(): bool
    {
        return $this->singleTrip;
    }

    public function getStatus(): TradeRouteStatus
    {
        return $this->status;
    }

    public function getCurrentLeg(): TradeRouteLeg
    {
        return $this->currentLeg;
    }

    public function getLastTripAt(): ?DateTimeImmutable
    {
        return $this->lastTripAt;
    }

    public function getTripCounter(): int
    {
        return $this->tripCounter;
    }

    public function setLeg(TradeRouteLeg $leg): void
    {
        $this->currentLeg = $leg;
    }

    /** T-312: Wohin die laufende Etappe geht. NULL bei AT_SOURCE: dort wartet die Route, geflogen wird nichts. */
    public function getLegDestination(): ?Planet
    {
        return match ($this->currentLeg) {
            TradeRouteLeg::AT_SOURCE => null,
            TradeRouteLeg::GOING_TO_TARGET, TradeRouteLeg::AT_TARGET => $this->targetPlanet,
            TradeRouteLeg::GOING_TO_SOURCE => $this->sourcePlanet,
        };
    }

    /** T-312: Die Flotte liegt am Ziel der laufenden Etappe oder ist dorthin unterwegs, oder es gibt keines. */
    public function isFleetOnCourse(Fleet $fleet): bool
    {
        $destination = $this->getLegDestination();

        return $destination === null
            || $fleet->getDestination() === $destination
            || ($fleet->isDocked() && $fleet->getRouteDestination() === null && $fleet->getOrigin() === $destination);
    }

    public function isResendingFleet(): bool
    {
        return $this->resendFleet;
    }

    public function setResendFleet(bool $resendFleet): void
    {
        $this->resendFleet = $resendFleet;
    }

    public function isDaily(): bool
    {
        return $this->daily !== null;
    }

    /** T-349: Eine Route mit Tagesmenge 0 läuft aus: sie fliegt noch nach Hause und endet dort. */
    public function isEnding(): bool
    {
        return $this->daily !== null && $this->outboundGoods[0]['target'] === 0;
    }

    /** T-349: Ändert Tagesmenge und Mindestbestand einer Route mit Tagesmenge. */
    public function setDailyAmount(int $perDay, ?int $reserve = null): void
    {
        if ($this->daily === null) {
            throw new LogicException('Trade route has no daily amount');
        }
        $good = RouteGood::fromArray($this->outboundGoods[0]);
        $this->outboundGoods = self::store([new RouteGood($good->resource, $perDay, $reserve ?? $good->reserve)]);
    }

    /** T-349: Zählt, was am Ziel angekommen ist. */
    public function recordLanded(int $amount, DateTimeImmutable $now): void
    {
        if ($this->daily === null || $amount === 0) {
            return;
        }
        $this->daily = [...$this->daily, 'day' => self::dayOf($now), 'landed' => $this->getLandedToday($now) + $amount, 'before' => $this->getLandedYesterday($now)];
    }

    /** T-349: Was die Fahrt ab hier noch abladen darf, ohne Vorrat für den Rückflug. Ohne Tagesmenge gibt es keine Grenze. */
    public function setDeliverable(int $cargo): void
    {
        if ($this->daily !== null) {
            $this->daily = [...$this->daily, 'aboard' => max(0, $cargo)];
        }
    }

    public function getDeliverable(): int
    {
        return $this->daily['aboard'] ?? PHP_INT_MAX;
    }

    /** T-349: Eine neue Route für dieselbe Aufgabe zählt weiter, sonst käme an diesem Tag mehr als die Tagesmenge. */
    public function continueCountOf(self $route): void
    {
        $this->daily = $route->daily;
    }

    /** T-349: Am laufenden Spieltag angekommen. Ein Spieltag sind 96 Ticks ab Mitternacht UTC. */
    public function getLandedToday(DateTimeImmutable $now): int
    {
        return $this->daily !== null && $this->daily['day'] === self::dayOf($now) ? $this->daily['landed'] : 0;
    }

    public function getLandedYesterday(DateTimeImmutable $now): int
    {
        return match (self::dayOf($now) - ($this->daily['day'] ?? 0)) {
            0 => $this->daily['before'],
            1 => $this->daily['landed'],
            default => 0,
        };
    }

    private static function dayOf(DateTimeImmutable $now): int
    {
        return intdiv($now->getTimestamp(), 86_400);
    }

    /** T-290: Pausiert sie schon, bleibt der erste Grund stehen. T-354, T-361: Nur die Pause des Spielers und ein verlorener Planet lösen die des Gouverneurs ab, sonst setzte er sie fort. */
    public function pause(TradeRoutePauseReason $reason): void
    {
        if (in_array($reason, [TradeRoutePauseReason::PLAYER, TradeRoutePauseReason::PLANET_LOST], true) && $this->status === TradeRouteStatus::PAUSED && $this->pauseReason === TradeRoutePauseReason::GOVERNOR) {
            $this->pauseReason = $reason;
        }
        if (!$this->status->isRunning()) {
            return;
        }
        $this->status = TradeRouteStatus::PAUSED;
        $this->pauseReason = $reason;
    }

    public function resume(): void
    {
        if ($this->status !== TradeRouteStatus::PAUSED) {
            return;
        }
        $this->status = $this->singleTrip ? TradeRouteStatus::SINGLE_TRIP : TradeRouteStatus::ACTIVE;
        $this->pauseReason = null;
    }

    public function getPauseReason(): ?TradeRoutePauseReason
    {
        return $this->pauseReason;
    }

    public function cancel(): void
    {
        $this->status = TradeRouteStatus::CANCELLED;
        $this->pauseReason = null;
    }

    /** T-290: Zählt die Hinfahrt genau einmal, auch wenn die Route danach am Ziel wartet oder dorthin zurückgeschickt wird. */
    public function recordOutboundDelivery(DateTimeImmutable $now): void
    {
        if ($this->outboundDelivered) {
            return;
        }
        $this->outboundDelivered = true;
        $this->recordCompletedLeg($now);
    }

    /** T-353: Die Flotte verlässt die Quelle. */
    public function startOutbound(DateTimeImmutable $now): void
    {
        $this->currentLeg = TradeRouteLeg::GOING_TO_TARGET;
        $this->lastDepartureAt = $now;
    }

    public function getLastDepartureAt(): ?DateTimeImmutable
    {
        return $this->lastDepartureAt;
    }

    /** T-353: Der letzte Abflug ist einen Tag her, oder es gab noch keinen: jetzt genügt jede Ladung. */
    public function isDailyTripDue(DateTimeImmutable $now): bool
    {
        return $this->lastDepartureAt === null
            || $now->getTimestamp() - $this->lastDepartureAt->getTimestamp() >= self::DAILY_TRIP_TICKS * TickLength::SECONDS;
    }

    /** T-290: Die Flotte verlässt das Ziel, die nächste Hinfahrt zählt wieder. */
    public function startReturn(): void
    {
        $this->currentLeg = TradeRouteLeg::GOING_TO_SOURCE;
        $this->outboundDelivered = false;
    }

    /** T-358: Notheimflug: die Fracht ist verfallen, die Flotte fliegt leer zur Quelle. Zu Ende gezählt wird die Rückkehr. */
    public function abandonTrip(): void
    {
        $this->resendFleet = false;
        if ($this->currentLeg !== TradeRouteLeg::AT_SOURCE) {
            $this->startReturn();
        }
    }

    public function recordCompletedLeg(DateTimeImmutable $now): void
    {
        $this->lastTripAt = $now;
        ++$this->tripCounter;
    }
}
