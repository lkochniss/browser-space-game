<?php

declare(strict_types=1);

namespace App\Probe\Model;

use App\Common\Doctrine\Type\ProbeIdType;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Probe\Repository\ProbeRepository;
use App\Probe\ValueObject\ProbeId;
use App\Probe\ValueObject\ProbeType;
use App\SolarSystem\Model\SolarSystem;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ProbeRepository::class)]
#[ORM\Table(name: 'probes')]
class Probe
{
    /**
     * Heimat-Planet (wo gebaut), auch im Flug.
     */
    #[ORM\ManyToOne(targetEntity: Planet::class)]
    #[ORM\JoinColumn(name: 'planet_id', referencedColumnName: 'id', nullable: true)]
    private ?Planet $planet = null;

    /**
     * Wallclock-Build wie bei Buildings (T-062). NULL = sofort fertig.
     */
    #[ORM\Column(name: 'finished_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $finishedAt = null;

    /** T-363: Wohin die Sonde fliegt, NULL vor dem Start. Bei der Ankunft ist sie verbraucht und wird gelöscht. */
    #[ORM\ManyToOne(targetEntity: SolarSystem::class)]
    #[ORM\JoinColumn(name: 'target_system_id', referencedColumnName: 'id', nullable: true)]
    private ?SolarSystem $targetSystem = null;

    /** Wer sie losgeschickt hat: er erfährt das Ergebnis, auch wenn der Bauplanet inzwischen verloren ist. */
    #[ORM\ManyToOne(targetEntity: Player::class)]
    #[ORM\JoinColumn(name: 'launched_by_id', referencedColumnName: 'id', nullable: true)]
    private ?Player $launchedBy = null;

    #[ORM\Column(name: 'arrives_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $arrivesAt = null;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: ProbeIdType::NAME)]
        private ProbeId $id,

        #[ORM\Column(type: 'string', length: 32, enumType: ProbeType::class)]
        private ProbeType $type,
    ) {
    }

    public function getId(): ProbeId
    {
        return $this->id;
    }

    public function getType(): ProbeType
    {
        return $this->type;
    }

    public function getPlanet(): ?Planet
    {
        return $this->planet;
    }

    public function setPlanet(?Planet $planet): void
    {
        $this->planet = $planet;
    }

    public function launch(Player $player, SolarSystem $target, DateTimeImmutable $arrivesAt): void
    {
        $this->launchedBy = $player;
        $this->targetSystem = $target;
        $this->arrivesAt = $arrivesAt;
    }

    public function isLaunched(): bool
    {
        return $this->targetSystem !== null;
    }

    public function getTargetSystem(): ?SolarSystem
    {
        return $this->targetSystem;
    }

    public function getLaunchedBy(): ?Player
    {
        return $this->launchedBy;
    }

    public function getArrivesAt(): ?DateTimeImmutable
    {
        return $this->arrivesAt;
    }

    public function getFinishedAt(): ?DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function setFinishedAt(?DateTimeImmutable $finishedAt): void
    {
        $this->finishedAt = $finishedAt;
    }

    public function isReady(?DateTimeImmutable $now = null): bool
    {
        if ($this->finishedAt === null) {
            return true;
        }
        if ($now === null) {
            return false;
        }

        return $this->finishedAt <= $now;
    }
}
