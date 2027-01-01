<?php

declare(strict_types=1);

namespace App\SolarSystem\Service;

use App\Common\Interface\ClockInterface;
use App\Common\Service\Randomizer;
use App\Discovery\Model\PlayerSystemDiscovery;
use App\Planet\Service\WildPlanetFactory;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\POI\Service\PirateNestPlacement;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * T-370: Erzeugt einen Außencluster hinter dem Sternentor eines Spielers: große, unbesiedelte Welten. Der Spieler hat die Systeme
 * damit entdeckt, erkunden muss er sie mit Sonden.
 */
readonly class OuterClusterService
{
    private const PLANETS_MIN = 2;
    private const PLANETS_MAX = 3;
    private const SIZES = [PlanetSize::LARGE, PlanetSize::HUGE];
    /** Ohne Gasriesen: dort fördert keine Mine. */
    private const TYPES = [
        PlanetType::TERRAN,
        PlanetType::BARREN,
        PlanetType::DESERT,
        PlanetType::ICE,
        PlanetType::VOLCANIC,
        PlanetType::OCEAN,
    ];

    public function __construct(
        private EntityManagerInterface $em,
        private Randomizer $randomizer,
        private WildPlanetFactory $planets,
        private SystemPlacementService $placement,
        private PlanetOrbitService $orbits,
        private ClockInterface $clock,
        private PirateNestPlacement $nests,
    ) {
    }

    /**
     * Speichert sofort, sonst sähe der nächste Außencluster im selben Tick seinen Platz als frei.
     *
     * @param SolarSystem            $gate  das System mit dem Sternentor
     * @param DateTimeImmutable|null $now   Stichzeit, ohne Angabe die Spielzeit
     *
     * @return list<SolarSystem>
     */
    public function open(Player $player, SolarSystem $gate, int $systemCount, ?DateTimeImmutable $now = null): array
    {
        $this->randomizer->useScope('outer-cluster:' . $player->getId());
        $sizes = [];
        for ($i = 0; $i < $systemCount; ++$i) {
            $sizes[] = $this->randomizer->intBetween(self::PLANETS_MIN, self::PLANETS_MAX);
        }
        $types = $this->planetTypes(array_sum($sizes));

        $systems = [];
        foreach ($sizes as $planetCount) {
            $system = SolarSystem::generate(SolarSystemId::generate());
            $system->moveBehindGate($gate);
            foreach (array_splice($types, 0, $planetCount) as $type) {
                $system->addPlanet($this->planets->create(PlanetId::generate(), $type, $this->pick(self::SIZES)));
            }
            $this->orbits->distribute($system);
            $this->nests->placeStrong($system);
            $systems[] = $system;
        }
        $this->placement->placeBehindGate($gate, $systems);

        foreach ($systems as $system) {
            $this->em->persist($system);
            $this->em->persist(PlayerSystemDiscovery::generate($player, $system, $now ?? $this->clock->now()));
        }
        $this->em->flush();

        return $systems;
    }

    /**
     * Ozeanwelt (Kunstharz) und Eis- oder Vulkanwelt (Tritium) sind garantiert, wie im Startcluster (T-369), und liegen irgendwo.
     *
     * @return list<PlanetType>
     */
    private function planetTypes(int $count): array
    {
        $types = [PlanetType::OCEAN, $this->pick([PlanetType::ICE, PlanetType::VOLCANIC])];
        while (count($types) < $count) {
            $types[] = $this->pick(self::TYPES);
        }
        for ($i = count($types) - 1; $i > 0; --$i) {
            $j = $this->randomizer->intBetween(0, $i);
            [$types[$i], $types[$j]] = [$types[$j], $types[$i]];
        }

        return $types;
    }

    /**
     * @template T
     *
     * @param non-empty-list<T> $choices
     *
     * @return T
     */
    private function pick(array $choices): mixed
    {
        return $choices[$this->randomizer->intBetween(0, count($choices) - 1)];
    }
}
