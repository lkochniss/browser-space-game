<?php

declare(strict_types=1);

namespace App\POI\Service;

use App\Common\Service\Randomizer;
use App\POI\Model\AsteroidField;
use App\POI\Model\FieldRespawn;
use App\POI\Repository\FieldRespawnRepository;
use App\POI\Repository\PoiRepository;
use App\POI\ValueObject\PoiId;
use App\Resource\ValueObject\ResourceCategory;
use App\Resource\ValueObject\ResourceType;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\Repository\SolarSystemRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-406: Ein leer abgebautes Asteroidenfeld erscheint nach 14 bis 28 Tagen neu: in einem anderen System desselben Clusters mit
 * weniger als zwei Asteroidenfeldern, sonst im selben. Im Welt-Tick kommt der Zufall aus dem Seed des Ticks.
 */
readonly class FieldRespawnService
{
    public const int MIN_DELAY_DAYS = 14;
    public const int MAX_DELAY_DAYS = 28;
    public const int AMOUNT_MIN = 20_000;
    public const int AMOUNT_MAX = 500_000;
    private const int MAX_FIELDS_PER_SYSTEM = 2;
    private const int MAX_RESOURCE_TYPES = 3;

    public function __construct(
        private EntityManagerInterface $em,
        private FieldRespawnRepository $respawns,
        private PoiRepository $pois,
        private SolarSystemRepository $systems,
        private Randomizer $randomizer,
    ) {
    }

    /** Merkt das leere Feld vor, ohne zu speichern. */
    public function schedule(AsteroidField $field, DateTimeImmutable $emptiedAt): void
    {
        if ($this->em->find(FieldRespawn::class, $field->getId()) !== null) {
            return;
        }
        $this->randomizer->useScope('field-respawn:' . $field->getId());
        $delay = $this->randomizer->intBetween(self::MIN_DELAY_DAYS * 86400, self::MAX_DELAY_DAYS * 86400);
        $this->em->persist(new FieldRespawn($field->getId(), $field->getSolarSystem(), $emptiedAt->modify(sprintf('+%d seconds', $delay))));
    }

    /** Legt die fälligen Felder an. */
    public function runTick(DateTimeImmutable $at): void
    {
        foreach ($this->respawns->findDue($at) as $respawn) {
            $this->randomizer->useScope('field-respawn:' . $respawn->getId());
            $system = $this->targetFor($respawn->getSolarSystem());
            $field = new AsteroidField(PoiId::generate(), $system, $this->nameIn($system), $this->contents());
            $system->addPoi($field);
            $this->em->persist($field);
            $this->em->remove($respawn);
            // Sofort, sonst zählte das nächste fällige Feld dieses nicht mit.
            $this->em->flush();
        }
    }

    private function targetFor(SolarSystem $origin): SolarSystem
    {
        $candidates = array_values(array_filter(
            $this->systems->findBy(['gateSystem' => $origin->getGateSystem()], ['id' => 'ASC']),
            fn (SolarSystem $system): bool => !$system->getId()->equals($origin->getId())
                && count($this->fieldsIn($system)) < self::MAX_FIELDS_PER_SYSTEM,
        ));

        return $candidates === [] ? $origin : $candidates[$this->randomizer->intBetween(0, count($candidates) - 1)];
    }

    /** @return list<AsteroidField> */
    private function fieldsIn(SolarSystem $system): array
    {
        return array_values(array_filter(
            $this->pois->findBySolarSystem($system),
            static fn (object $poi): bool => $poi instanceof AsteroidField,
        ));
    }

    private function nameIn(SolarSystem $system): string
    {
        $taken = array_map(static fn (AsteroidField $field): ?string => $field->getName(), $this->fieldsIn($system));
        $number = 1;
        while (in_array($name = sprintf('Asteroid Belt #%d', $number), $taken, true)) {
            ++$number;
        }

        return $name;
    }

    /** @return array<string, int> 1 bis 3 verschiedene Erze */
    private function contents(): array
    {
        $ores = array_values(array_filter(
            ResourceType::cases(),
            static fn (ResourceType $type): bool => $type->getCategory() === ResourceCategory::FINITE,
        ));
        $contents = [];
        for ($i = $this->randomizer->intBetween(1, self::MAX_RESOURCE_TYPES); $i > 0; --$i) {
            [$ore] = array_splice($ores, $this->randomizer->intBetween(0, count($ores) - 1), 1);
            $contents[$ore->value] = $this->randomizer->intBetween(self::AMOUNT_MIN, self::AMOUNT_MAX);
        }

        return $contents;
    }
}
