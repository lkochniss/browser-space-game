<?php

declare(strict_types=1);

namespace App\Governor\Model;

use App\Building\Model\Building;
use App\Common\Doctrine\Type\GovernorPostIdType;
use App\Crew\Model\Crew;
use App\Governor\Repository\GovernorPostRepository;
use App\Governor\ValueObject\GovernorDeed;
use App\Governor\ValueObject\GovernorPostId;
use App\Governor\ValueObject\GovernorTask;
use App\Planet\Model\Planet;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * T-348: Ein Gouverneur im Amt auf einer Kolonie. Die Zeile entsteht beim Einsetzen und verschwindet beim Abberufen.
 *
 * Gespeichert ist nur, was sich nicht aus dem Planeten ableiten lässt: der laufende Bau und der Bericht. Was ihn blockiert,
 * rechnet `GovernorPlanner` jedes Mal neu.
 */
#[ORM\Entity(repositoryClass: GovernorPostRepository::class)]
#[ORM\Table(name: 'governor_posts')]
class GovernorPost
{
    /** So viele Einträge behält der Bericht. */
    public const REPORT_LENGTH = 5;

    /** Der letzte Bau, den er begonnen hat, auch wenn er schon fertig ist. */
    #[ORM\Column(name: 'project_id', type: 'string', length: 36, nullable: true)]
    private ?string $projectId = null;

    /** @var list<array<string, mixed>> das Neueste zuerst, `GovernorDeed::toArray()` */
    #[ORM\Column(name: 'report', type: 'json')]
    private array $report = [];

    /** @var array{id: string, resource: string, target: string, per_day: int}|null T-349: `GovernorTask::toArray()` */
    #[ORM\Column(name: 'task', type: 'json', nullable: true)]
    private ?array $task = null;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: GovernorPostIdType::NAME)]
        private GovernorPostId $id,

        #[ORM\OneToOne(targetEntity: Crew::class)]
        #[ORM\JoinColumn(name: 'crew_id', referencedColumnName: 'id', unique: true, nullable: false)]
        private Crew $governor,

        #[ORM\OneToOne(targetEntity: Planet::class)]
        #[ORM\JoinColumn(name: 'planet_id', referencedColumnName: 'id', unique: true, nullable: false)]
        private Planet $planet,

        #[ORM\Column(name: 'since', type: 'datetime_immutable')]
        private DateTimeImmutable $since,
    ) {
    }

    public function getId(): GovernorPostId
    {
        return $this->id;
    }

    public function getGovernor(): Crew
    {
        return $this->governor;
    }

    public function getPlanet(): Planet
    {
        return $this->planet;
    }

    public function getSince(): DateTimeImmutable
    {
        return $this->since;
    }

    /** Sein Bau, solange er läuft. Bricht der Spieler ihn ab oder reißt das Gebäude ab, ist der Gouverneur wieder frei. */
    public function getRunningProject(DateTimeImmutable $now): ?Building
    {
        foreach ($this->planet->getBuildings() as $building) {
            if ((string) $building->getId() === $this->projectId) {
                return $building->isReady($now) || $building->isBeingDemolished() ? null : $building;
            }
        }

        return null;
    }

    public function startProject(Building $building, GovernorDeed $deed): void
    {
        $this->projectId = (string) $building->getId();
        $this->report($deed);
    }

    public function getTask(): ?GovernorTask
    {
        return $this->task === null ? null : GovernorTask::fromArray($this->task);
    }

    public function setTask(?GovernorTask $task): void
    {
        $this->task = $task?->toArray();
    }

    public function report(GovernorDeed $deed): void
    {
        $this->report = array_slice([$deed->toArray(), ...$this->report], 0, self::REPORT_LENGTH);
    }

    /** @return list<GovernorDeed> das Neueste zuerst */
    public function getReport(): array
    {
        return array_map(GovernorDeed::fromArray(...), $this->report);
    }
}
