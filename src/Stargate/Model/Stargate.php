<?php

declare(strict_types=1);

namespace App\Stargate\Model;

use App\Common\Doctrine\Type\StargateIdType;
use App\Player\Model\Player;
use App\Resource\ValueObject\ResourceType;
use App\Stargate\Repository\StargateRepository;
use App\Stargate\ValueObject\StargateId;
use Doctrine\ORM\Mapping as ORM;
use LogicException;

/**
 * T-279: Das Sternentor eines Spielers. Die Zeile entsteht mit der ersten begonnenen Stufe. Es läuft höchstens eine Stufe, die nach
 * den fertigen.
 */
#[ORM\Entity(repositoryClass: StargateRepository::class)]
#[ORM\Table(name: 'stargates')]
class Stargate
{
    #[ORM\Column(name: 'completed_stages', type: 'integer')]
    private int $completedStages = 0;

    #[ORM\Column(name: 'stage_started', type: 'boolean')]
    private bool $stageStarted = false;

    #[ORM\Column(name: 'paused', type: 'boolean')]
    private bool $paused = false;

    /** @var array<string, int> für die laufende Stufe, ResourceType-Wert => Menge */
    #[ORM\Column(name: 'delivered', type: 'json')]
    private array $delivered = [];

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: StargateIdType::NAME)]
        private StargateId $id,

        #[ORM\OneToOne(targetEntity: Player::class)]
        #[ORM\JoinColumn(name: 'player_id', referencedColumnName: 'id', unique: true, nullable: false)]
        private Player $player,
    ) {
    }

    public function getId(): StargateId
    {
        return $this->id;
    }

    public function getPlayer(): Player
    {
        return $this->player;
    }

    public function getCompletedStages(): int
    {
        return $this->completedStages;
    }

    /** Die begonnene Stufe, auch pausiert. */
    public function getRunningStage(): ?int
    {
        return $this->stageStarted ? $this->completedStages + 1 : null;
    }

    public function isPaused(): bool
    {
        return $this->paused;
    }

    public function getDelivered(ResourceType $type): int
    {
        return $this->delivered[$type->value] ?? 0;
    }

    public function startNextStage(): void
    {
        $this->assertStarted(false);
        $this->stageStarted = true;
    }

    public function setPaused(bool $paused): void
    {
        $this->assertStarted(true);
        $this->paused = $paused;
    }

    /** Nur nach der Abbuchung durch den StockLedger aufrufen. */
    public function deliver(ResourceType $type, int $amount): void
    {
        $this->assertStarted(true);
        $this->delivered[$type->value] = $this->getDelivered($type) + $amount;
    }

    public function completeStage(): void
    {
        $this->assertStarted(true);
        ++$this->completedStages;
        $this->stageStarted = false;
        $this->paused = false;
        $this->delivered = [];
    }

    private function assertStarted(bool $expected): void
    {
        if ($this->stageStarted !== $expected) {
            throw new LogicException($expected ? 'No stargate stage is started.' : 'A stargate stage is already started.');
        }
    }
}
