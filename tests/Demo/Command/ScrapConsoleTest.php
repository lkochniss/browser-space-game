<?php

declare(strict_types=1);

namespace App\Tests\Demo\Command;

use App\Building\ValueObject\BuildingType;
use App\Planet\Model\Planet;
use App\POI\Model\DebrisField;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Battle\NestWorld;

/** T-396: Vom Kampf bis zum Rohstoff nur mit Menüpunkten. */
final class ScrapConsoleTest extends ConsoleTestCase
{
    use NestWorld;

    public function test_scrap_goes_from_the_battle_to_the_recycling_plant(): void
    {
        $this->home->getPopulation()->grow(200);
        $this->building($this->home, BuildingType::SPACEPORT);
        $this->building($this->home, BuildingType::RECYCLING_PLANT, 5);
        foreach ($this->home->getResources() as $resource) {
            $resource->setAmount(0);
        }
        foreach (Ship::TANK_RESOURCES as $type) {
            $this->home->ensureResource($type)->setAmount(1000);
        }
        $salvager = new Ship(ShipId::generate(), ShipType::SALVAGE, 0, 0, 0, 0, 500);
        $salvager->setPlanet($this->home);
        $this->em->persist($salvager);
        $this->fleetAt($this->player, $this->home);
        $before = array_map(static fn (DebrisField $f): string => (string) $f->getId(), $this->em->getRepository(DebrisField::class)->findAll());

        $this->play(['Piratennest angreifen', '1', '1', 'Beenden']);
        $this->em->clear();
        $field = array_values(array_filter(
            $this->em->getRepository(DebrisField::class)->findAll(),
            static fn (DebrisField $f): bool => !in_array((string) $f->getId(), $before, true),
        ))[0];
        $ship = (string) $salvager->getId();

        // Eisenerz, Kohle, Kupfererz, sechs andere, Trümmer gering, mittel, hoch.
        $shares = ['30', '30', '30', '0', '0', '0', '0', '0', '0', '10', '0', '0'];
        $output = $this->text($this->play([
            'Galaxie',
            'Status',
            'Schüttgut aufteilen', ...$shares,
            'Bergung starten', $ship, (string) $field->getId(), 'Trümmer (gering)', 'Ohne Grenze',
            'Zeit vorspulen', '+1 h',
            'Fracht entladen', $ship, 'Trümmer (gering)', '30',
            'Status',
            'Zeit vorspulen', '+1 h',
            'Beenden',
        ]));

        self::assertSame(3, substr_count($output, 'Trümmerfeld, Inhalt 300 Eisenbarren, 100 Stahl, 30 Trümmer (gering), 5 Trümmer (mittel)')
            + substr_count($output, '(Inhalt 300 Eisenbarren, 100 Stahl, 30 Trümmer (gering), 5 Trümmer (mittel))'));
        self::assertStringContainsString('30 Trümmer (gering) entladen', $output);
        self::assertStringContainsString('Trümmer (gering)=30', $output);
        $this->em->clear();
        $home = $this->em->find(Planet::class, $this->home->getId());
        self::assertSame(0, $home->getResourceAmount(ResourceType::DEBRIS_LOW));
        self::assertGreaterThan(0, $home->getResourceAmount(ResourceType::COPPER_ORE) + $home->getResourceAmount(ResourceType::COAL));
    }

    private function text(string $output): string
    {
        return (string) preg_replace('/\s+/', ' ', $output);
    }
}
