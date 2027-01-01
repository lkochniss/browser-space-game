<?php

declare(strict_types=1);

namespace App\Tests\Playthrough;

use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Governor\GovernedColonies;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\TimeAdvanceService;
use DateTimeImmutable;

/**
 * T-348: Kolonien, um die sich ab der Gründung nur ein Gouverneur kümmert. Der Spieler baut und erforscht nichts.
 */
final class GovernorThirtyDaysTest extends IntegrationTestCase
{
    use GovernedColonies;

    private const DAY = 86_400;
    private const SETTLERS = 50;

    /** So viele trägt die Mitgift mindestens, ohne Lieferung. Wo es Eisenerz gibt, füllt sich die Kolonie. */
    private const SURVIVORS = [
        'terran' => 200, 'barren' => 200, 'volcanic' => 200,
        'ocean' => 100, 'gas_giant' => 40, 'desert' => 30, 'ice' => 20,
    ];

    private Player $player;

    protected function setUp(): void
    {
        parent::setUp();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->player = self::getContainer()->get(DemoSession::class)->reset();
    }

    public function test_thirty_days_without_the_player_on_every_planet_type(): void
    {
        $colonies = [];
        foreach (PlanetType::cases() as $type) {
            $colonies[$type->value] = $this->founded($type);
            $this->govern($colonies[$type->value]);
        }
        $alone = $this->founded(PlanetType::TERRAN);

        $people = $buildings = [];
        for ($day = 1; $day <= 30; ++$day) {
            $this->advance(self::DAY);
            foreach ($colonies as $type => $colony) {
                $planet = $this->fresh($colony);
                $people[$type][$day] = $planet->getPopulation()->getTotal();
                self::assertGreaterThanOrEqual(self::SURVIVORS[$type], $people[$type][$day], "$type, Tag $day");
                self::assertGreaterThanOrEqual($buildings[$type] ?? 0, $planet->getBuildings()->count(), "$type, Tag $day: nichts abgerissen");
                $buildings[$type] = $planet->getBuildings()->count();
                self::assertGreaterThanOrEqual(0, $planet->getPowerBalance(self::getContainer()->get(AdjustableClock::class)->now()), "$type, Tag $day");
            }
        }

        foreach ($people as $type => $byDay) {
            self::assertGreaterThanOrEqual($byDay[10], $byDay[30], "$type schrumpft nach dem ersten Mangel nicht weiter");
        }
        self::assertSame(0, $this->fresh($alone)->getPopulation()->getTotal(), 'Gegenprobe: ohne Gouverneur stirbt die Kolonie');
    }

    /** Keine Sackgasse: sobald eine andere Kolonie mit Eisenerz einen Transporter hat, wächst auch der Gasriese wieder. */
    public function test_a_transporter_lifts_a_starving_colony_out_of_its_shortage(): void
    {
        $giant = $this->founded(PlanetType::GAS_GIANT);
        $this->govern($giant);
        $this->advance(5 * self::DAY);
        self::assertLessThanOrEqual(60, $this->fresh($giant)->getPopulation()->getTotal());

        $source = $this->founded(PlanetType::VOLCANIC);
        $this->govern($source);
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 0, cargoVolumeCapacity: 200);
        $ship->setPlanet($source);
        $this->em->persist($ship);
        $this->em->flush();
        $this->advance(5 * self::DAY);

        self::assertGreaterThan(190, $this->fresh($giant)->getPopulation()->getTotal());
        self::assertGreaterThan(190, $this->fresh($source)->getPopulation()->getTotal(), 'die Quelle hungert nicht dafür');
    }

    /** Mit der Mitgift einer Gründung (`ColonizePlanetCommandService`), ohne ein Gebäude. */
    private function founded(PlanetType $type): Planet
    {
        $stock = [ResourceType::IRON_ORE->value => match ($type) {
            PlanetType::TERRAN => 300,
            PlanetType::OCEAN, PlanetType::BARREN, PlanetType::VOLCANIC => 400,
            PlanetType::ICE => 500,
            PlanetType::GAS_GIANT => 600,
            PlanetType::DESERT => 800,
        }, ResourceType::COAL->value => 25];
        $consumption = new PopulationConsumptionConfig();
        foreach ($consumption->getSupplies($type) as $supply) {
            $stock[$supply->value] = 192 * $consumption->getDemandPerTick($supply, $type, 100);
        }
        return $this->colony($this->player(), $type, people: self::SETTLERS, stock: $stock);
    }

    private function player(): Player
    {
        return $this->fresh($this->player);
    }

    private function advance(int $seconds): void
    {
        self::getContainer()->get(TimeAdvanceService::class)->advance($this->player->getId(), $seconds);
    }
}
