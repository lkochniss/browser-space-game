<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use App\Research\Service\ResearchTree;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipClass;
use App\Tests\Ship\WarshipYard;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** T-398: Alle Kampfschiffklassen auf der Flottenseite, mit Grund, solange etwas fehlt. */
final class WarshipBuildPageTest extends WebTestCase
{
    use WarshipYard;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Planet $home;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->home = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer()->getPlanets()->first();
    }

    #[DataProvider('warships')]
    public function test_the_class_can_be_built_once_everything_is_there(ShipClass $class): void
    {
        $this->readyFor($this->home, $class);
        $option = $this->client->request('GET', '/fleets')->filter(sprintf('[data-option="%s"]', $class->value));
        self::assertCount(0, $option->filter('[data-blocker]'));
        self::assertCount(0, $option->filter('button[disabled]'));

        $this->client->submit($option->filter('form')->form());

        self::assertStringContainsString($class->getLabel(), $this->client->followRedirect()->filter('[data-flash="success"]')->text());
        $ships = $this->em->getRepository(Ship::class)->findAll();
        self::assertCount(1, $ships);
        self::assertSame($class, $ships[0]->getShipClass());
    }

    public function test_every_class_names_what_is_missing_next(): void
    {
        $this->yard($this->home, 1);
        $tree = self::getContainer()->get(ResearchTree::class);
        $research = static fn (ShipClass $c): string => sprintf(
            'Für den Bau (%s) fehlt die Forschung %s.',
            $c->getLabel(),
            $tree->get((string) $c->getRequiredResearchSlug())->name,
        );
        $captain = static fn (ShipClass $c): string => sprintf('Für den Bau (%s) brauchst du einen freien Captain.', $c->getLabel());

        // Werft Stufe 1: nur Fregatten kommen an der Stufe vorbei.
        $this->assertBlockers(static fn (ShipClass $c): string => match (true) {
            $c->getRequiredShipyardLevel() > 1 => sprintf(
                'Für den Bau (%s) braucht die Raumwerft Stufe %d, sie hat Stufe 1.',
                $c->getLabel(),
                ['destroyer' => 3, 'cruiser' => 5, 'battleship' => 8, 'carrier' => 8][$c->getFamily()],
            ),
            $c->getTier() > 1 => $research($c),
            default => $captain($c),
        });

        $this->reload();
        $this->yard($this->home, 8);
        $this->assertBlockers(static fn (ShipClass $c): string => $c->getTier() > 1 ? $research($c) : $captain($c));

        $this->reload();
        foreach (ShipClass::cases() as $class) {
            if ($class->getTier() > 1) {
                $this->research($this->home, $class);
            }
        }
        $this->assertBlockers($captain);

        $this->reload();
        $this->captain($this->home);
        foreach ($this->home->getResources() as $stock) {
            $stock->setAmount(0);
        }
        $this->em->flush();
        $this->assertBlockers(static fn (ShipClass $c): string => 'Zu wenig Stahl: ');

        $this->reload();
        // Battleship Mk III deckt jeden Posten aller Klassen.
        $this->materials($this->home, ShipClass::BATTLESHIP_MK3);
        $this->assertBlockers(static fn (ShipClass $c): ?string => $c->getTier() > 1 || $c->getFamily() !== 'frigate' ? 'Zu wenig freie Bevölkerung: ' : null, onlyBlocked: true);
    }

    /** Nach einer Anfrage ist der Planet nicht mehr verwaltet. */
    private function reload(): void
    {
        $this->home = $this->em->find(Planet::class, $this->home->getId());
    }

    /** @param \Closure(ShipClass): ?string $expected */
    private function assertBlockers(\Closure $expected, bool $onlyBlocked = false): void
    {
        $page = $this->client->request('GET', '/fleets');
        $checked = 0;
        foreach (ShipClass::cases() as $class) {
            $option = $page->filter(sprintf('[data-planet="%s"] [data-option="%s"]', $this->home->getId(), $class->value));
            self::assertCount(1, $option, $class->value);
            $reason = $expected($class);
            if ($onlyBlocked && $option->filter('[data-blocker]')->count() === 0) {
                // Genug freie Einwohner für kleine Schiffe.
                self::assertLessThanOrEqual($this->home->getPopulation()->getFree(), (new \App\Ship\Service\ShipBlueprintRegistry())->get($class)->populationCost, $class->value);
                continue;
            }
            self::assertStringContainsString('Gesperrt: ' . $reason, $option->filter('[data-blocker]')->text(), $class->value);
            self::assertCount(1, $option->filter('button[disabled]'), $class->value);
            ++$checked;
        }
        self::assertGreaterThan(0, $checked);
    }
}
