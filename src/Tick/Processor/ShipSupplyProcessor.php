<?php

declare(strict_types=1);

namespace App\Tick\Processor;

use App\Planet\Model\Planet;
use App\POI\Model\DebrisField;
use App\POI\ValueObject\PoiId;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\Repository\ShipRepository;
use App\Tick\Interface\TickProcessorInterface;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * T-012 Schiff-Life-Support pro Tick.
 *
 * Pro fertigem Schiff (isReady):
 * - dockedAt-Planet: zieht 1 W + 1 F + 1 O aus Planet-Storage. Falls Planet-Storage leer:
 *   drain Schiff-Storage; falls auch leer → Schiff stirbt.
 * - undocked (planet=null): drain Schiff-Storage; falls leer → Schiff stirbt.
 *
 * Schiff-Death (T-012-Decision):
 * - Besatzung und Passagiere gehen verloren, abgezogen an ihrem Heimatplaneten (T-213).
 * - T-021: kleines DebrisField (1-3 DEBRIS_LOW) spawnt im Heim-System.
 *
 * Hinweis: Undocked-Schiffe haben in T-012 noch keine Quelle (kein Movement). Der Code
 * behandelt den Fall trotzdem konsistent — T-017 wird Movement aktivieren.
 */
#[AsTaggedItem(priority: 20)]
readonly class ShipSupplyProcessor implements TickProcessorInterface
{
    public const CONSUMPTION_PER_TICK = 1;

    public function __construct(
        private ShipRepository $shipRepository,
        private EntityManagerInterface $em,
        private StockLedger $stock = new StockLedger(),
    ) {
    }

    public function process(Planet $planet, ?DateTimeImmutable $now = null): void
    {
        foreach ($this->shipRepository->findByPlanet($planet) as $ship) {
            if (!$ship->isReady($now)) {
                continue;
            }
            $this->supplyDockedShip($planet, $ship);
        }
    }

    private function supplyDockedShip(Planet $planet, Ship $ship): void
    {
        $waterFromPlanet = $this->stock->consume($planet, ResourceType::WATER, self::CONSUMPTION_PER_TICK);
        $foodFromPlanet = $this->stock->consume($planet, ResourceType::FOOD, self::CONSUMPTION_PER_TICK);
        $oxygenFromPlanet = $this->stock->consume($planet, ResourceType::OXYGEN, self::CONSUMPTION_PER_TICK);

        $waterShortage = self::CONSUMPTION_PER_TICK - $waterFromPlanet;
        $foodShortage = self::CONSUMPTION_PER_TICK - $foodFromPlanet;
        $oxygenShortage = self::CONSUMPTION_PER_TICK - $oxygenFromPlanet;

        if ($waterShortage === 0 && $foodShortage === 0 && $oxygenShortage === 0) {
            return;
        }

        $newWater = $ship->getSupplyWater() - $waterShortage;
        $newFood = $ship->getSupplyFood() - $foodShortage;
        $newOxygen = $ship->getSupplyOxygen() - $oxygenShortage;

        if ($newWater < 0 || $newFood < 0 || $newOxygen < 0) {
            $this->killShip($planet, $ship);

            return;
        }

        $ship->setSupplies($newWater, $newFood, $newOxygen);
    }

    private function killShip(Planet $planet, Ship $ship): void
    {
        $this->stock->loseShipPopulation($ship);

        // T-021: Mini-DebrisField im Heim-System spawnen, wenn System bekannt.
        $sys = $planet->getSolarSystem();
        if ($sys !== null) {
            $debris = new DebrisField(
                id: PoiId::generate(),
                solarSystem: $sys,
                name: sprintf('Schiff-Wrack (%s)', $ship->getType()->value),
                contents: [ResourceType::DEBRIS_LOW->value => 2],
            );
            $sys->addPoi($debris);
            $this->em->persist($debris);
        }

        $this->em->remove($ship);
    }
}
