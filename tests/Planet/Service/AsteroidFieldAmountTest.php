<?php

declare(strict_types=1);

namespace App\Tests\Planet\Service;

use App\Demo\Service\DemoSession;
use App\POI\Model\AsteroidField;
use App\Planet\Service\ClaimStartPlanetCommandService;
use App\SolarSystem\Model\SolarSystem;
use App\SolarSystem\ValueObject\SolarSystemId;
use App\Tests\Integration\IntegrationTestCase;

/**
 * T-255: Menge je Rohstoff in Asteroidenfeldern.
 */
final class AsteroidFieldAmountTest extends IntegrationTestCase
{
    public function test_generated_amounts_span_exactly_200000_to_500000(): void
    {
        // Der Zufall ist nicht setzbar: viele Felder erzeugen, damit beide Ränder des Bereichs erreicht werden
        $generate = new \ReflectionMethod(ClaimStartPlanetCommandService::class, 'generateAsteroidFields');
        $service = self::getContainer()->get(ClaimStartPlanetCommandService::class);
        $amounts = [];
        for ($i = 0; $i < 1000; $i++) {
            $system = SolarSystem::generate(SolarSystemId::generate());
            $generate->invoke($service, $system);
            foreach ($system->getPois() as $field) {
                self::assertInstanceOf(AsteroidField::class, $field);
                array_push($amounts, ...array_values($field->getContents()));
            }
        }

        // Rund 2000 Werte: dass ein Randstreifen von 10.000 leer bleibt, ist praktisch unmöglich
        self::assertGreaterThan(1000, count($amounts));
        self::assertGreaterThanOrEqual(200_000, min($amounts));
        self::assertLessThan(210_000, min($amounts));
        self::assertLessThanOrEqual(500_000, max($amounts));
        self::assertGreaterThan(490_000, max($amounts));
    }

    public function test_demo_asteroid_field_is_within_the_bounds(): void
    {
        // Die Demo legt ihr Feld nur an, wenn der Zufall keines erzeugt hat: erst alle entfernen
        $session = self::getContainer()->get(DemoSession::class);
        $session->getOrCreatePlayer();
        foreach ($this->em->getRepository(AsteroidField::class)->findAll() as $field) {
            $this->em->remove($field);
        }
        $this->em->flush();
        (new \ReflectionMethod(DemoSession::class, 'ensureDemoGalaxyContent'))->invoke($session);
        $this->em->flush();
        $this->em->clear();

        $demo = $this->em->getRepository(AsteroidField::class)->findOneBy(['name' => 'Demo Asteroid Belt']);

        self::assertNotNull($demo);
        self::assertNotEmpty($demo->getContents());
        foreach ($demo->getContents() as $amount) {
            self::assertGreaterThanOrEqual(200_000, $amount);
            self::assertLessThanOrEqual(500_000, $amount);
        }
    }
}
