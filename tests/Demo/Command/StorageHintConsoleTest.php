<?php

declare(strict_types=1);

namespace App\Tests\Demo\Command;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Service\AdjustableClock;
use App\Demo\Command\InteractiveDemoCommand;
use App\Demo\Service\DemoActionLogger;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Planet\BulkShares;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;
use ReflectionClass;
use ReflectionProperty;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * T-263: Menü-Markierung und Meldung bei Kosten über der Lagergrenze.
 */
final class StorageHintConsoleTest extends IntegrationTestCase
{
    private string $tmpDir;
    private Planet $planet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmpDir = sys_get_temp_dir() . '/storage-hint-' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir);
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->planet = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer()->getPlanets()->first();
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->tmpDir . '/var/*') ?: []);
        @rmdir($this->tmpDir . '/var');
        @rmdir($this->tmpDir);
        parent::tearDown();
    }

    public function test_the_ship_menu_marks_the_large_transporter_and_the_rejection_says_raise_the_limit(): void
    {
        $this->addReady(BuildingType::SHIPYARD);

        $output = $this->play(['Schiff bauen', 'Großer Transporter', 'Beenden']);

        self::assertMatchesRegularExpression('/Großer Transporter \([^)]*\) \[über Lagergrenze: Eisenbarren 333\]/u', $output);
        self::assertStringContainsString(
            'Lagerplatz fehlt: Eisenbarren kostet 1000, die Grenze ist 333. Grenze anheben (Lagergrenzen).',
            $output,
        );
        // Unter der Grenze bleibt ein Eintrag ohne Kennzeichen.
        self::assertMatchesRegularExpression('/Standardschiff \([^)]*\) \[\d+ ?\] Kolonieschiff/u', $output);
    }

    /** T-271 */
    public function test_the_status_shows_the_percentage_only_when_workers_are_missing(): void
    {
        self::assertStringNotContainsString('ARBEITERMANGEL', $this->play(['Status', 'Beenden']));

        // Bedarf: 20 neue Minen zu 5, die geschenkten Startgebäude zählen nicht. Da sind die 50 vom Start.
        for ($i = 0; $i < 20; ++$i) {
            $this->addReady(BuildingType::IRON_MINE);
        }

        self::assertStringContainsString(
            '[ARBEITERMANGEL: 50 von 100 Arbeitern, Förderung und Verarbeitung bei 50%]',
            $this->play(['Status', 'Beenden']),
        );
    }

    public function test_the_ship_menu_shows_the_colony_ship_price_of_150_iron_bars(): void
    {
        $this->addReady(BuildingType::SHIPYARD);

        $output = $this->play(['Schiff bauen', 'Standardschiff', 'Beenden']);

        self::assertStringContainsString('Kolonieschiff (150 Eisenbarren, 50 Bevölkerung, 60 min', $output);
    }

    /** T-339 */
    public function test_the_ship_menu_shows_the_large_transporter_price_with_titanium_bars(): void
    {
        $this->addReady(BuildingType::SHIPYARD);

        $output = $this->play(['Schiff bauen', 'Standardschiff', 'Beenden']);

        self::assertStringContainsString('Großer Transporter (1000 Eisenbarren, 200 Aluminiumerz, 25 Titanbarren, 100 Bevölkerung, 120 min', $output);
    }

    /** T-340 */
    public function test_the_building_menu_says_why_the_industrial_complex_does_not_go_here(): void
    {
        $this->em->persist(\App\Research\Model\PlayerResearch::generate($this->planet->getPlayer(), 'metallurgy'));
        $this->em->flush();

        $output = $this->play(['Gebäude bauen', 'Industriekomplex', 'Beenden']);

        $reason = 'Der Industriekomplex geht nur auf einer Kolonie, nicht auf deinem Heimatplaneten.';
        self::assertStringContainsString('🔒 Industriekomplex (500 Eisenbarren, 200 Silizium, 30 Bevölkerung) — ' . $reason, $output);
        self::assertStringContainsString('Fehler: ' . $reason, $output);
    }

    /** T-339 */
    public function test_the_building_menu_shows_the_shield_module_price_of_the_planetary_shield(): void
    {
        $output = $this->play(['Gebäude bauen', 'Eisenmine', 'Beenden']);

        self::assertMatchesRegularExpression('/Planetenschild \(800 Stahl, 100 Chip, 50 Verbundstoff, 20 Schildmodul, 40 Bevölkerung[,)]/u', $output);
    }

    public function test_the_building_and_upgrade_menus_mark_and_name_the_depot_when_the_kind_is_too_small(): void
    {
        $hq = null;
        foreach ($this->planet->getBuildings() as $building) {
            if ($building->getType() === BuildingType::HQ) {
                $hq = $building;
            }
        }
        self::assertNotNull($hq);
        (new ReflectionProperty(Building::class, 'level'))->setValue($hq, 8);
        $this->em->flush();
        $label = 'Hauptquartier → Stufe 9 (';
        BulkShares::set($this->planet, [ResourceType::IRON_ORE->value => 0]);
        // T-385: Markiert wird nur, was der Bestand nicht deckt.
        $this->planet->getResource(ResourceType::IRON_ORE)->setAmount(0);
        $this->em->flush();

        $output = $this->play(['Gebäude bauen', 'Eisenmine', 'Beenden']);
        self::assertMatchesRegularExpression('/Eisenmine \([^)]*\) \[über Lagergrenze: Eisenerz 0\]/u', $output);

        // Gekennzeichnete Einträge wählt man über die Nummer.
        $index = (string) (1 + array_search($this->fresh($hq), array_values($this->planet->getBuildings()->toArray()), true));
        $output = $this->play(['Gebäude ausbauen', $index, 'Beenden']);
        self::assertStringContainsString($label, $output);
        self::assertMatchesRegularExpression(
            '/Lagerplatz fehlt: Eisenerz kostet \d+, die Grenze ist 0\. Depot der Art Schüttgutlager ausbauen\./u',
            $output,
        );
    }

    public function test_the_probe_menu_marks_and_the_rejection_names_the_limit(): void
    {
        $this->addReady(BuildingType::PROBE_LAB);
        $this->planet->setStorageLimitPercent(ResourceType::IRON_BAR, 1);
        $this->em->flush();
        $this->planet->getResource(ResourceType::IRON_BAR)?->setAmount(0);
        $this->em->flush();

        $output = $this->play(['Sonde bauen', 'Systemsonde', 'Beenden']);

        self::assertMatchesRegularExpression('/Systemsonde \([^)]*\) \[über Lagergrenze: Eisenbarren 13\]/u', $output);
        self::assertStringContainsString(
            'Lagerplatz fehlt: Eisenbarren kostet 30, die Grenze ist 13. Grenze anheben (Lagergrenzen).',
            $output,
        );
    }

    public function test_research_is_marked_and_its_rejection_names_the_limit(): void
    {
        $this->addReady(BuildingType::RESEARCH_LAB);
        $this->addReady(BuildingType::IRON_MINE);
        BulkShares::set($this->planet, [ResourceType::IRON_ORE->value => 0]);
        $this->planet->getResource(ResourceType::IRON_ORE)->setAmount(0);
        $this->em->flush();

        $output = $this->play(['Forschung', (string) $this->planet->getId(), 'Grundlagen-Bergbau', 'Beenden']);

        self::assertMatchesRegularExpression('/Grundlagen-Bergbau Stufe 1 \([^)]*\) \[über Lagergrenze: Eisenerz 0\]/u', $output);
        self::assertStringContainsString(
            'Lagerplatz fehlt: Eisenerz kostet 100, die Grenze ist 0. Anteile neu verteilen (Schüttgut aufteilen), bei vollem Lager auch Bestand abwerfen.',
            $output,
        );
    }

    public function test_costs_under_the_limit_show_no_hint(): void
    {
        $this->addReady(BuildingType::PROBE_LAB);
        $this->planet->getResource(ResourceType::IRON_BAR)?->setAmount(0);
        $this->em->flush();

        $output = $this->play(['Sonde bauen', 'Systemsonde', 'Beenden']);

        self::assertStringContainsString('Zu wenig Eisenbarren', $output);
        self::assertStringNotContainsString('über Lagergrenze', $output);
        self::assertStringNotContainsString('Lagerplatz fehlt', $output);
    }

    /** T-357 */
    public function test_discarding_without_confirmation_keeps_the_stock(): void
    {
        $before = $this->planet->getResourceAmount(ResourceType::IRON_ORE);

        $output = $this->play(['Bestand abwerfen', 'Eisenerz', '5', 'no', 'Beenden']);

        self::assertStringContainsString('5 Eisenerz unwiderruflich abwerfen?', $output);
        self::assertStringContainsString('Nichts abgeworfen.', $output);
        self::assertSame($before, $this->planet->getResourceAmount(ResourceType::IRON_ORE));
    }

    private function addReady(BuildingType $type): void
    {
        $building = Building::createNewBuilding($type);
        $building->setFinishedAt(new DateTimeImmutable('2000-01-01'));
        $this->planet->addBuilding($building);
        $this->em->persist($building);
        $this->em->flush();
    }

    /**
     * @param list<string> $inputs
     */
    private function play(array $inputs): string
    {
        $args = [];
        foreach ((new ReflectionClass(InteractiveDemoCommand::class))->getConstructor()->getParameters() as $parameter) {
            $name = $parameter->getName();
            $args[$name] = match ($name) {
                'kernelEnv' => 'demo',
                'projectDir' => $this->tmpDir,
                'logger' => new DemoActionLogger($this->tmpDir),
                default => self::getContainer()->get((string) $parameter->getType()),
            };
        }
        $tester = new CommandTester(new InteractiveDemoCommand(...$args));
        $tester->setInputs($inputs);
        self::assertSame(0, $tester->execute([]));
        $this->planet = $this->fresh($this->planet);

        return preg_replace('/\s+/', ' ', $tester->getDisplay());
    }
}
