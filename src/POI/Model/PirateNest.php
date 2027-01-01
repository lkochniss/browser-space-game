<?php

declare(strict_types=1);

namespace App\POI\Model;

use App\POI\ValueObject\NestStrength;
use App\POI\ValueObject\PoiId;
use App\SolarSystem\Model\SolarSystem;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * T-074: Ein festes Piratennest. Es greift nie selbst an. Seine Hülle steht nicht hier: Jeder Angriff trifft auf die volle.
 */
#[ORM\Entity]
class PirateNest extends Poi
{
    private const RETURN_AFTER = '+3 days';

    #[ORM\Column(name: 'nest_strength', type: 'string', length: 16, nullable: true, enumType: NestStrength::class)]
    private NestStrength $strength;

    /** Besiegt bis zu dieser Spielzeit. NULL: noch nie besiegt. */
    #[ORM\Column(name: 'nest_returns_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $returnsAt = null;

    public function __construct(PoiId $id, SolarSystem $solarSystem, NestStrength $strength, ?string $name = null)
    {
        parent::__construct($id, $solarSystem, $name);
        $this->strength = $strength;
    }

    public function getStrength(): NestStrength
    {
        return $this->strength;
    }

    public function isStanding(DateTimeImmutable $now): bool
    {
        return $this->returnsAt === null || $this->returnsAt <= $now;
    }

    public function getReturnsAt(): ?DateTimeImmutable
    {
        return $this->returnsAt;
    }

    public function defeat(DateTimeImmutable $now): void
    {
        $this->returnsAt = $now->modify(self::RETURN_AFTER);
    }
}
