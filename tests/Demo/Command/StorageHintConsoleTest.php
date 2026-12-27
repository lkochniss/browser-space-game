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

        $output = $this->play(['Build Ship', 'transport_large', 'Quit']);

        self::assertMatchesRegularExpression('/transport_large \([^)]*\) \[über Lagergrenze: iron_bar 333\]/u', $output);
        self::assertStringContainsString(
            'Lagerplatz fehlt: Eisenbarren kostet 1000, die Grenze ist 333. Grenze anheben (Lagergrenzen).',
            $output,
        );
        // Unter der Grenze bleibt ein Eintrag ohne Kennzeichen.
        self::assertMatchesRegularExpression('/generic \([^)]*\) \[colony_ship/u', $output);
    }

    /** T-271 */
    public function test_the_status_shows_the_percentage_only_when_workers_are_missing(): void
    {
        self::assertStringNotContainsString('WORKERS LOW', $this->play(['Status', 'Quit']));

        // Bedarf: 20 neue Minen zu 5, die geschenkten Startgebäude zählen nicht. Da sind die 50 vom Start.
        for ($i = 0; $i < 20; ++$i) {
            $this->addReady(BuildingType::IRON_MINE);
        }

        self::assertStringContainsString(
            '[WORKERS LOW: 50 of 100, mining and refining at 50%]',
            $this->play(['Status', 'Quit']),
        );
    }

    public function test_the_ship_menu_shows_the_colony_ship_price_of_150_iron_bars(): void
    {
        $this->addReady(BuildingType::SHIPYARD);

        $output = $this->play(['Build Ship', 'generic', 'Quit']);

        self::assertStringContainsString('colony_ship (150 iron_bar, 50 pop, 60min', $output);
    }

    /** T-339 */
    public function test_the_ship_menu_shows_the_large_transporter_price_with_titanium_bars(): void
    {
        $this->addReady(BuildingType::SHIPYARD);

        $output = $this->play(['Build Ship', 'generic', 'Quit']);

        self::assertStringContainsString('transport_large (1000 iron_bar, 200 aluminum_ore, 25 titanium_bar, 100 pop, 120min', $output);
    }

    /** T-340 */
    public function test_the_building_menu_says_why_the_industrial_complex_does_not_go_here(): void
    {
        $this->em->persist(\App\Research\Model\PlayerResearch::generate($this->planet->getPlayer(), 'metallurgy'));
        $this->em->flush();

        $output = $this->play(['Build Building', 'industrial_complex', 'Quit']);

        $reason = 'Der Industriekomplex geht nur auf einer Kolonie, nicht auf deinem Heimatplaneten.';
        self::assertStringContainsString('🔒 industrial_complex (500 iron_bar, 200 silicon, 30 pop) — ' . $reason, $output);
        self::assertStringContainsString('Fehler: ' . $reason, $output);
    }

    /** T-339 */
    public function test_the_building_menu_shows_the_shield_module_price_of_the_planetary_shield(): void
    {
        $output = $this->play(['Build Building', 'iron_mine', 'Quit']);

        self::assertMatchesRegularExpression('/planetary_shield \(800 steel, 100 chip, 50 composite, 20 shield_module, 40 pop[,)]/u', $output);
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
        $label = sprintf('hq L8 (id=%s)', $hq->getId());
        $this->planet->setStorageLimitPercent(ResourceType::IRON_ORE, 0);
        $this->em->flush();

        $output = $this->play(['Build Building', 'iron_mine', 'Quit']);
        self::assertMatchesRegularExpression('/iron_mine \([^)]*\) \[über Lagergrenze: iron_ore 0\]/u', $output);

        // Gekennzeichnete Einträge wählt man über die Nummer.
        $index = (string) array_search($this->fresh($hq), $this->planet->getBuildings()->toArray(), true);
        $output = $this->play(['Upgrade Building', $index, 'Quit']);
        self::assertStringContainsString($label . ' [über Lagergrenze: iron_ore 0', $output);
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

        $output = $this->play(['Build Probe', 'system', 'Quit']);

        self::assertMatchesRegularExpression('/system \([^)]*\) \[über Lagergrenze: iron_bar 13\]/u', $output);
        self::assertStringContainsString(
            'Lagerplatz fehlt: Eisenbarren kostet 30, die Grenze ist 13. Grenze anheben (Lagergrenzen).',
            $output,
        );
    }

    public function test_research_is_marked_and_its_rejection_names_the_limit(): void
    {
        $this->addReady(BuildingType::RESEARCH_LAB);
        $this->addReady(BuildingType::IRON_MINE);
        $this->planet->setStorageLimitPercent(ResourceType::IRON_ORE, 0);
        $this->planet->getResource(ResourceType::IRON_ORE)->setAmount(0);
        $this->em->flush();

        $output = $this->play(['Forschung', (string) $this->planet->getId(), 'basic_mining', 'Quit']);

        self::assertMatchesRegularExpression('/basic_mining L1 \([^)]*\) \[über Lagergrenze: iron_ore 0\]/u', $output);
        self::assertStringContainsString(
            'Lagerplatz fehlt: Eisenerz kostet 100, die Grenze ist 0. Grenze anheben (Lagergrenzen).',
            $output,
        );
    }

    public function test_costs_under_the_limit_show_no_hint(): void
    {
        $this->addReady(BuildingType::PROBE_LAB);
        $this->planet->getResource(ResourceType::IRON_BAR)?->setAmount(0);
        $this->em->flush();

        $output = $this->play(['Build Probe', 'system', 'Quit']);

        self::assertStringContainsString('Zu wenig Eisenbarren', $output);
        self::assertStringNotContainsString('über Lagergrenze', $output);
        self::assertStringNotContainsString('Lagerplatz fehlt', $output);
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
