<?php

declare(strict_types=1);

namespace App\Tests\Ship;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Common\Service\AdjustableClock;
use App\Crew\Model\Crew;
use App\Crew\ValueObject\CrewId;
use App\Crew\ValueObject\CrewStatus;
use App\Crew\ValueObject\CrewType;
use App\Planet\Model\Planet;
use App\Research\Model\PlayerResearch;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Service\ShipBlueprintRegistry;
use App\Ship\ValueObject\ShipClass;
use DateTimeImmutable;

/**
 * T-398: Werft, Forschung, Captain, Rohstoffe und Bevölkerung für ein Kampfschiff, je einzeln.
 *
 * @property \Doctrine\ORM\EntityManagerInterface $em
 */
trait WarshipYard
{
    private function yard(Planet $planet, int $level): void
    {
        $yard = new Building(BuildingId::generate(), BuildingType::SHIPYARD, $level);
        $yard->setFinishedAt(new DateTimeImmutable('2000-01-01'));
        $planet->addBuilding($yard);
        $this->em->persist($yard);
        $this->em->flush();
    }

    private function research(Planet $planet, ShipClass $class): void
    {
        $this->em->persist(PlayerResearch::generate($planet->getPlayer(), (string) $class->getRequiredResearchSlug(), 1));
        $this->em->flush();
    }

    private function captain(Planet $planet): void
    {
        $this->em->persist(new Crew(CrewId::generate(), $planet->getPlayer(), CrewType::CAPTAIN, CrewStatus::IDLE));
        $this->em->flush();
    }

    /** Genau die Baukosten, ohne Rücksicht aufs Lager (das prüft WarshipReachabilityTest). */
    private function materials(Planet $planet, ShipClass $class): void
    {
        foreach ((new ShipBlueprintRegistry())->get($class)->buildCost as $resource => $amount) {
            $planet->ensureResource(ResourceType::from($resource))->setAmount($amount);
        }
        $this->em->flush();
    }

    private function crowd(Planet $planet): void
    {
        $hub = new Building(BuildingId::generate(), BuildingType::HUB, 10);
        $planet->addBuilding($hub);
        $this->em->persist($hub);
        $planet->recalculatePopulationCap(self::getContainer()->get(AdjustableClock::class)->now());
        $planet->getPopulation()->grow(1000);
        $this->em->flush();
    }

    /** Alle Voraussetzungen, die Werft genau auf der verlangten Stufe. */
    private function readyFor(Planet $planet, ShipClass $class): void
    {
        $this->yard($planet, $class->getRequiredShipyardLevel());
        if ($class->getRequiredResearchSlug() !== null) {
            $this->research($planet, $class);
        }
        $this->captain($planet);
        $this->materials($planet, $class);
        $this->crowd($planet);
    }

    /** @return iterable<string, array{ShipClass}> */
    public static function warships(): iterable
    {
        foreach (ShipClass::cases() as $class) {
            yield $class->value => [$class];
        }
    }
}
