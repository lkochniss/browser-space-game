<?php

declare(strict_types=1);

namespace App\Building\Model;

use App\Building\Repository\BuildingRepository;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Doctrine\Type\BuildingIdType;
use App\Planet\Model\Planet;
use App\Resource\ValueObject\StorageKind;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: BuildingRepository::class)]
#[ORM\Table(name: 'buildings')]
class Building
{
    #[ORM\ManyToOne(targetEntity: Planet::class, inversedBy: 'buildings')]
    #[ORM\JoinColumn(name: 'planet_id', referencedColumnName: 'id', nullable: true)]
    private ?Planet $planet = null;

    /**
     * Real-time construction completion timestamp. NULL = ready instantly.
     * T-062 will use this for the wall-clock construction mechanic; T-009 leaves it null.
     */
    #[ORM\Column(name: 'finished_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $finishedAt = null;

    /**
     * T-068 Defense-Buildings: aktueller HP-Pool. Battle reduziert. Repair
     * setzt zurück auf `computeMaxHp()`. Non-Defense-Buildings haben hier
     * stets `computeMaxHp() = 0`.
     */
    #[ORM\Column(name: 'current_hp', type: 'integer', options: ['default' => 0])]
    private int $currentHp = 0;

    /**
     * T-068 Cooldown-Stamp für Repair-Mechanik (24h). NULL = nie repariert.
     */
    #[ORM\Column(name: 'last_repair_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $lastRepairAt = null;

    /**
     * T-257: Gewählte Lagerart je Depot-Stufe, in Baureihenfolge. NULL bei anderen Gebäuden
     * und bei Lagerhäusern aus alten Spielständen.
     *
     * @var list<string>|null
     */
    #[ORM\Column(name: 'storage_kinds', type: 'json', nullable: true)]
    private ?array $storageKinds = null;

    /** T-261: Ende des laufenden Abrisses. NULL = kein Abriss. */
    #[ORM\Column(name: 'demolish_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $demolishAt = null;

    /**
     * T-261: Wie viele der obersten Stufen bezahlt wurden. Startgebäude waren gratis und
     * bringen beim Abriss nichts. NULL = 0.
     */
    #[ORM\Column(name: 'paid_levels', type: 'integer', nullable: true)]
    private ?int $paidLevels = null;

    /** T-361: Zustand der obersten Stufe in Prozent, er sinkt nur in einer Ruine. NULL = 100. */
    #[ORM\Column(name: 'condition_percent', type: 'integer', nullable: true)]
    private ?int $condition = null;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: BuildingIdType::NAME)]
        private BuildingId $id,

        #[ORM\Column(type: 'string', length: 32, enumType: BuildingType::class)]
        private BuildingType $type,

        #[ORM\Column(type: 'integer')]
        private int $level,
    ) {
    }

    /** Ohne $storageKind zählt die erste Stufe eines Depots als Schüttgutlager. */
    public static function createNewBuilding(BuildingType $type, ?StorageKind $storageKind = null, ?BuildingId $id = null): self
    {
        $building = new self(
            $id ?? BuildingId::generate(),
            $type,
            1
        );
        if ($storageKind !== null) {
            $type->assertStorageKind($storageKind);
            $building->storageKinds = [$storageKind->value];
        }

        return $building;
    }

    public function getId(): BuildingId
    {
        return $this->id;
    }

    public function getType(): BuildingType
    {
        return $this->type;
    }

    public function setType(BuildingType $type): void
    {
        $this->type = $type;
    }

    public function getLevel(): int
    {
        return $this->level;
    }

    public function setLevel(int $level): void
    {
        // Eine zurückgenommene Stufe war bezahlt und zählt nicht mehr.
        $this->paidLevels = max(0, $this->getPaidLevels() - max(0, $this->level - $level));
        $this->level = $level;
        // Eine zurückgenommene Stufe nimmt ihre Lagerart mit.
        if ($this->storageKinds !== null) {
            $this->storageKinds = array_slice($this->storageKinds, 0, $level);
        }
    }

    /**
     * T-257: Lagerart jeder Depot-Stufe, leer bei anderen Gebäuden. Stufen ohne Wahl (alte
     * Lagerhäuser) zählen als Schüttgutlager.
     *
     * @return list<StorageKind>
     */
    public function getStorageKinds(): array
    {
        if ($this->type !== BuildingType::DEPOT) {
            return [];
        }
        $kinds = array_map(StorageKind::from(...), array_slice($this->storageKinds ?? [], 0, $this->level));

        return array_pad($kinds, $this->level, StorageKind::BULK);
    }

    /**
     * T-257: Nächste Stufe, beim Depot mit der Lagerart, die sie vergrößert.
     */
    public function raiseLevel(?StorageKind $storageKind = null): void
    {
        $this->type->assertStorageKind($storageKind);
        if ($storageKind !== null) {
            $kinds = [...$this->getStorageKinds(), $storageKind];
            $this->storageKinds = array_map(static fn (StorageKind $kind): string => $kind->value, $kinds);
        }
        ++$this->level;
    }

    /**
     * T-257: Lagervolumen in m³, das dieses Gebäude gerade zur Lagerart beiträgt.
     */
    public function getStorageVolume(StorageKind $kind, ?DateTimeImmutable $now = null): int
    {
        return $this->storageVolumeAtLevel($kind, $this->getEffectiveLevel($now));
    }

    /** T-261: Lagervolumen der gebauten Stufen, auch wenn das Gebäude gerade nicht wirkt. */
    public function getBuiltStorageVolume(StorageKind $kind): int
    {
        return $this->storageVolumeAtLevel($kind, $this->level);
    }

    private function storageVolumeAtLevel(StorageKind $kind, int $level): int
    {
        $volume = $this->type->getStorageContribution($kind) * $level;
        foreach (array_slice($this->getStorageKinds(), 0, $level) as $chosen) {
            $volume += $chosen === $kind ? BuildingType::DEPOT_VOLUME_PER_LEVEL : 0;
        }

        return $volume;
    }

    public function getPaidLevels(): int
    {
        return $this->paidLevels ?? 0;
    }

    /** T-261: Die oberste Stufe wurde mit Rohstoffen und Bevölkerung bezahlt. */
    public function recordPaidLevel(): void
    {
        $this->paidLevels = min($this->level, $this->getPaidLevels() + 1);
    }

    public function getDemolishAt(): ?DateTimeImmutable
    {
        return $this->demolishAt;
    }

    public function startDemolition(DateTimeImmutable $until): void
    {
        $this->demolishAt = $until;
    }

    public function isBeingDemolished(): bool
    {
        return $this->demolishAt !== null;
    }

    /** T-361: Anteil in Prozent, mit dem Förderung und Verarbeitung laufen. Schäden aus einem Kampf stehen in `getCurrentHp()`. */
    public function getCondition(): int
    {
        return $this->condition ?? 100;
    }

    /** T-361: Zustand für Anzeige und Reparatur: bei Verteidigung zählen auch die Trefferpunkte. */
    public function getOverallCondition(): int
    {
        $maxHp = $this->computeMaxHp();

        return $maxHp === 0 ? $this->getCondition() : min($this->getCondition(), intdiv($this->currentHp * 100, $maxHp));
    }

    /**
     * T-361: Verfall einer Ruine. Bei 0 ist die oberste Stufe weg, und die darunter beginnt bei 100.
     *
     * @return bool FALSE: es war die letzte Stufe, das Gebäude ist weg
     */
    public function decay(int $points): bool
    {
        $left = $this->getCondition() - $points;
        if ($left > 0) {
            $this->condition = $left;
            $this->setCurrentHp(min($this->currentHp, intdiv($this->computeMaxHp() * $left, 100)));

            return true;
        }
        if ($this->level <= 1) {
            return false;
        }
        $this->setLevel($this->level - 1);
        $this->restore();

        return true;
    }

    /** T-361: Zustand und Trefferpunkte wieder voll. */
    public function restore(): void
    {
        $this->condition = null;
        $this->restoreFullHp();
    }

    /**
     * T-361: Beendet Bau, Ausbau oder Abriss ohne Rückgabe. Ein Ausbau fällt auf die alte Stufe zurück, ein Abriss findet nicht statt.
     *
     * @return bool FALSE: es war ein Neubau, das Gebäude ist weg
     */
    public function abandonJob(DateTimeImmutable $now): bool
    {
        $this->demolishAt = null;
        if (!$this->isReady($now)) {
            if ($this->level <= 1) {
                return false;
            }
            $this->setLevel($this->level - 1);
            $this->setCurrentHp($this->currentHp);
        }
        $this->finishedAt = null;

        return true;
    }

    public function getPlanet(): ?Planet
    {
        return $this->planet;
    }

    public function setPlanet(?Planet $planet): void
    {
        $this->planet = $planet;
    }

    public function getFinishedAt(): ?DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function setFinishedAt(?DateTimeImmutable $finishedAt): void
    {
        $this->finishedAt = $finishedAt;
    }

    /**
     * T-062: Ist die Bauzeit abgelaufen? Wirkungen rechnen mit `getEffectiveLevel()`.
     *
     * Semantik:
     * - `finishedAt === null` → instant ready (Legacy / Test-Fixtures ohne Wall-Clock)
     * - `finishedAt !== null && now === null` → konservativ: NICHT ready
     *   (kein Clock-Kontext zur Verfügung — Aufrufer muss Clock liefern)
     * - `finishedAt !== null && now !== null` → ready wenn `finishedAt <= now`
     */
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

    /**
     * T-236/T-214: Level, mit dem alle Wirkungen rechnen (Produktion, Strom, Verteidigung,
     * Freischaltungen, Lager, Boni). Ein Neubau wirkt noch nicht (0),
     * ein Ausbau wirkt mit der alten Stufe weiter (`level` ist beim Ausbau schon das Ziel-Level).
     * Während des Abrisses wirkt nichts (T-261).
     */
    public function getEffectiveLevel(?DateTimeImmutable $now = null): int
    {
        if ($this->isBeingDemolished()) {
            return 0;
        }

        return $this->isReady($now) ? $this->level : max(0, $this->level - 1);
    }

    /**
     * T-068: Max-HP basiert auf BuildingType × Level. Defense-Buildings haben
     * Werte > 0 (Stats-Tabelle); andere returnen 0.
     */
    public function computeMaxHp(): int
    {
        return $this->type->getMaxHpPerLevel() * $this->level;
    }

    public function getCurrentHp(): int
    {
        return $this->currentHp;
    }

    public function setCurrentHp(int $hp): void
    {
        $this->currentHp = max(0, min($this->computeMaxHp(), $hp));
    }

    /** T-068: Schaden anwenden. Returnt verbleibende HP. */
    public function takeDamage(int $amount): int
    {
        $this->currentHp = max(0, $this->currentHp - $amount);

        return $this->currentHp;
    }

    /** T-068: Setzt HP auf Maximum (für Build-Complete + Repair). */
    public function restoreFullHp(): void
    {
        $this->currentHp = $this->computeMaxHp();
    }

    public function getLastRepairAt(): ?DateTimeImmutable
    {
        return $this->lastRepairAt;
    }

    public function setLastRepairAt(?DateTimeImmutable $when): void
    {
        $this->lastRepairAt = $when;
    }

    /** T-068: Defense-Building ist nur wirksam wenn currentHp > 0. */
    public function isOperational(?DateTimeImmutable $now = null): bool
    {
        if ($this->getEffectiveLevel($now) === 0) {
            return false;
        }
        if (!$this->type->isDefenseBuilding()) {
            return true;
        }

        return $this->currentHp > 0;
    }
}
