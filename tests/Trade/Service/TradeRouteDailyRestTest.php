<?php

declare(strict_types=1);

namespace App\Tests\Trade\Service;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Planet\ValueObject\PlanetSize;
use App\Planet\ValueObject\PlanetType;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Resource\Service\PopulationConsumptionConfig;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Trade\Model\TradeRoute;
use App\Trade\Service\TradeRouteLoadPlanner;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\TradeRouteId;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * T-349: `withDeliverableRest()`. 200 m³ Laderaum und Wasser (1 m³): die Route startet ab 20. Ohne Datenbank.
 */
final class TradeRouteDailyRestTest extends TestCase
{
    /** @return iterable<string, array{int, int, int, bool, int}> Tagesmenge, heute gelandet, Vorrat der Quelle, Raumhafen, Ladung */
    public static function rests(): iterable
    {
        yield 'Rest 10 wäre nie angekommen: diese Fahrt nimmt weniger' => [210, 0, 1000, true, 190];
        yield 'Rest 19, knapp unter der Grenze' => [219, 0, 1000, true, 199];
        yield 'Rest 20 lohnt allein: volle Ladung' => [220, 0, 1000, true, 200];
        yield 'kein Rest' => [200, 0, 1000, true, 200];
        yield 'zählt, was heute schon da ist' => [400, 190, 1000, true, 190];
        yield 'Menge zu klein für zwei Fahrten: nichts abgezogen' => [30, 0, 25, true, 25];
        yield 'Quelle gibt wenig: Rest groß genug' => [210, 0, 50, true, 50];
        // 168 sollen ankommen, dafür 210 laden. Ohne Raumhafen nur Fünferlose.
        yield 'ohne Raumhafen' => [168, 0, 1000, false, 190];
    }

    #[DataProvider('rests')]
    public function test_a_rest_below_the_start_limit_travels_with_the_last_full_trip(int $perDay, int $landed, int $stock, bool $hasSpaceport, int $expected): void
    {
        $now = new DateTimeImmutable('2030-01-01 12:00:00');
        $player = new Player(PlayerId::generate());
        [$source, $target] = [$this->planet($player), $this->planet($player)];
        if ($hasSpaceport) {
            $target->addBuilding(Building::createNewBuilding(BuildingType::SPACEPORT));
        }
        $source->ensureResource(ResourceType::WATER)->setAmount($stock);
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 0, cargoVolumeCapacity: 200);
        $route = TradeRoute::createDaily(TradeRouteId::generate(), $player, $source, $target, $ship, new RouteGood(ResourceType::WATER, $perDay, 0));
        $route->recordLanded($landed, $now);
        $planner = new TradeRouteLoadPlanner(new PopulationConsumptionConfig());

        $load = $planner->plan($route, true, $now);

        self::assertSame([ResourceType::WATER->value => $expected], $load->amounts);
        self::assertTrue($planner->isWorthTheTrip($route, $load, $now));
    }

    private function planet(Player $player): Planet
    {
        $planet = Planet::generatePlanet(PlanetId::generate(), PlanetType::TERRAN, PlanetSize::MEDIUM);
        $player->claimPlanet($planet);

        return $planet;
    }
}
