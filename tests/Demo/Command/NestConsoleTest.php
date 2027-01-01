<?php

declare(strict_types=1);

namespace App\Tests\Demo\Command;

use App\Building\ValueObject\BuildingType;
use App\Crew\Model\Crew;
use App\Crew\ValueObject\CrewId;
use App\Crew\ValueObject\CrewStatus;
use App\Crew\ValueObject\CrewType;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipClass;
use App\Tests\Battle\NestWorld;

/** T-074: Piratennester und die erste Fregatte in der Konsole. */
final class NestConsoleTest extends ConsoleTestCase
{
    use NestWorld;

    public function test_the_galaxy_shows_the_nest_and_an_attack_reports_the_outcome(): void
    {
        $this->fleetAt($this->player, $this->home);

        $output = $this->text($this->play(['Galaxie', 'Piratennest angreifen', '1', '1', 'Galaxie', 'Piratennest angreifen', 'Beenden']));

        self::assertStringContainsString('schwach, Hülle 1500, Schaden 60 je Runde, steht', $output);
        self::assertStringContainsString('ist zerstört. Übrig bleibt ein Trümmerfeld mit 300 Eisenbarren, 100 Stahl, 30 Trümmer (gering), 5 Trümmer (mittel). Keine Verluste.', $output);
        self::assertMatchesRegularExpression('/zerstört, zurück in (7[2-9]|[89]\d|1[01]\d|120) h/u', $output);
        self::assertStringContainsString('In deinen erkundeten Systemen steht gerade kein Piratennest.', $output);
        // Nur das Nest im erkundeten Heimatsystem.
        self::assertSame(1, substr_count(strstr($output, 'Sieg', true), ', steht'));
    }

    public function test_a_lost_battle_names_the_ship_and_its_captain(): void
    {
        $fleet = $this->fleetAt($this->player, $this->home, null);
        $fleet->getShips()->first()->setShipClass(ShipClass::FRIGATE_MK1);
        $captain = new Crew(CrewId::generate(), $this->player, CrewType::CAPTAIN, CrewStatus::IDLE);
        $captain->assignToShip($fleet->getShips()->first());
        $this->em->persist($captain);
        $this->em->flush();
        $this->em->getConnection()->executeStatement("UPDATE pois SET nest_strength = 'strong' WHERE type = 'pirate_nest'");
        $this->em->clear();

        $output = $this->text($this->play(['Piratennest angreifen', '1', '1', 'Beenden']));

        self::assertStringContainsString('Niederlage: Piratennest #', $output);
        self::assertMatchesRegularExpression('/Verloren: Fregatte Mk I #\w{4} \(Captain #\w{4} (ist tot|hat überlebt und ist wieder frei)\)\./u', $output);
    }

    public function test_without_a_fleet_the_reason_is_shown(): void
    {
        $output = $this->text($this->play(['Piratennest angreifen', '1', 'Beenden']));

        self::assertStringContainsString('Keine deiner Flotten liegt im System dieses Piratennests.', $output);
    }

    public function test_the_first_frigate_can_be_built(): void
    {
        $this->building($this->home, BuildingType::SHIPYARD);
        $this->home->ensureResource(ResourceType::STEEL)->setAmount(500);
        $this->home->ensureResource(ResourceType::IRON_BAR)->setAmount(200);
        $this->em->flush();

        $output = $this->text($this->play(['Schiff bauen', 'Fregatte Mk I', 'Beenden']));
        self::assertStringContainsString('Für den Bau (Fregatte Mk I) brauchst du einen freien Captain.', $output);

        $this->em->persist(new Crew(CrewId::generate(), $this->em->find($this->player::class, $this->player->getId()), CrewType::CAPTAIN, CrewStatus::IDLE));
        $this->em->flush();
        $output = $this->text($this->play(['Schiff bauen', 'Fregatte Mk I', 'Beenden']));
        self::assertStringContainsString('Bau gestartet: Fregatte Mk I', $output);
        self::assertSame(ShipClass::FRIGATE_MK1, $this->em->getRepository(Ship::class)->findAll()[0]->getShipClass());
    }

    private function text(string $output): string
    {
        return (string) preg_replace('/\s+/', ' ', $output);
    }
}
