<?php

declare(strict_types=1);

namespace App\Research\Model;

use App\Common\Doctrine\Type\ResearchIdType;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Research\Repository\QueuedResearchRepository;
use App\Research\ValueObject\ResearchId;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * T-303: Vorgemerkte Forschung. Stufe, Kosten und Dauer stehen erst beim Start fest.
 */
#[ORM\Entity(repositoryClass: QueuedResearchRepository::class)]
#[ORM\Table(name: 'research_queue')]
class QueuedResearch
{
    /**
     * @param list<string> $boosterPlanetIds
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: ResearchIdType::NAME)]
        private ResearchId $id,

        #[ORM\ManyToOne(targetEntity: Player::class)]
        #[ORM\JoinColumn(name: 'player_id', referencedColumnName: 'id', nullable: false)]
        private Player $player,

        #[ORM\Column(name: 'node_slug', type: 'string', length: 64)]
        private string $nodeSlug,

        /** Reihenfolge, die kleinste startet zuerst. Lücken sind erlaubt. */
        #[ORM\Column(name: 'position', type: 'integer')]
        private int $position,

        #[ORM\Column(name: 'queued_at', type: 'datetime_immutable')]
        private DateTimeImmutable $queuedAt,

        #[ORM\Column(name: 'primary_planet_id', type: 'string', length: 36, nullable: true)]
        private ?string $primaryPlanetId = null,

        #[ORM\Column(name: 'booster_planet_ids', type: 'json')]
        private array $boosterPlanetIds = [],
    ) {
    }

    public function getId(): ResearchId
    {
        return $this->id;
    }

    public function getPlayer(): Player
    {
        return $this->player;
    }

    public function getNodeSlug(): string
    {
        return $this->nodeSlug;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getQueuedAt(): DateTimeImmutable
    {
        return $this->queuedAt;
    }

    /** NULL: beim Start zählt das stärkste Labor. */
    public function getPrimaryPlanetId(): ?PlanetId
    {
        return $this->primaryPlanetId === null ? null : new PlanetId($this->primaryPlanetId);
    }

    /** @return list<PlanetId> */
    public function getBoosterPlanetIds(): array
    {
        return array_map(static fn (string $id): PlanetId => new PlanetId($id), array_values($this->boosterPlanetIds));
    }
}
