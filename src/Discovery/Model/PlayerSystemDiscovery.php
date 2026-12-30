<?php

declare(strict_types=1);

namespace App\Discovery\Model;

use App\Common\Doctrine\Type\DiscoveryIdType;
use App\Discovery\Repository\PlayerSystemDiscoveryRepository;
use App\Discovery\ValueObject\DiscoveryId;
use App\Player\Model\Player;
use App\SolarSystem\Model\SolarSystem;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * T-018: Der Spieler weiß, dass es dieses System gibt (der Eintrag selbst). T-363: `exploredAt` sagt, dass er auch seine Planeten
 * kennt. POI-Entdeckung folgt mit T-087.
 */
#[ORM\Entity(repositoryClass: PlayerSystemDiscoveryRepository::class)]
#[ORM\Table(name: 'player_system_discoveries')]
#[ORM\UniqueConstraint(name: 'uniq_player_system', columns: ['player_id', 'solar_system_id'])]
class PlayerSystemDiscovery
{
    /** T-363: NULL: nur entdeckt, die Planeten sind unbekannt. */
    #[ORM\Column(name: 'explored_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $exploredAt = null;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: DiscoveryIdType::NAME)]
        private DiscoveryId $id,

        #[ORM\ManyToOne(targetEntity: Player::class)]
        #[ORM\JoinColumn(name: 'player_id', referencedColumnName: 'id', nullable: false)]
        private Player $player,

        #[ORM\ManyToOne(targetEntity: SolarSystem::class)]
        #[ORM\JoinColumn(name: 'solar_system_id', referencedColumnName: 'id', nullable: false)]
        private SolarSystem $solarSystem,

        #[ORM\Column(type: 'datetime_immutable')]
        private DateTimeImmutable $discoveredAt,
    ) {
    }

    public static function generate(Player $player, SolarSystem $system, DateTimeImmutable $now): self
    {
        return new self(DiscoveryId::generate(), $player, $system, $now);
    }

    public function getId(): DiscoveryId
    {
        return $this->id;
    }

    public function getPlayer(): Player
    {
        return $this->player;
    }

    public function getSolarSystem(): SolarSystem
    {
        return $this->solarSystem;
    }

    public function getDiscoveredAt(): DateTimeImmutable
    {
        return $this->discoveredAt;
    }

    public function getExploredAt(): ?DateTimeImmutable
    {
        return $this->exploredAt;
    }

    public function isExplored(): bool
    {
        return $this->exploredAt !== null;
    }

    /** Ein späterer Aufruf ändert nichts. */
    public function markExplored(DateTimeImmutable $at): void
    {
        $this->exploredAt ??= $at;
    }
}
