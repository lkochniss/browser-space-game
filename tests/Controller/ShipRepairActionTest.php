<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Building\Model\Building;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Demo\Service\DemoSession;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** T-392: Reparatur auf der Schiffsseite. */
final class ShipRepairActionTest extends WebTestCase
{
    public function test_the_fleet_page_shows_the_hull_and_repairs(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $client->request('GET', '/');
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $home = self::getContainer()->get(DemoSession::class)->findPlayer()->getPlanets()->first();
        $home->addBuilding(new Building(BuildingId::generate(), BuildingType::SHIPYARD, 1));
        $home->ensureResource(ResourceType::IRON_BAR)->setAmount(100);
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 0, 0, 0, 0, 200);
        $ship->setPlanet($home);
        $ship->setBattleCurrentHp(50);
        $em->persist($ship);
        $em->flush();

        $card = $client->request('GET', '/fleets')->filter(sprintf('[data-repair-ship="%s"]', $ship->getId()));
        self::assertStringContainsString('Hülle 50 von 100', $card->text());
        self::assertStringContainsString('20 Eisenbarren', $card->filter('[data-cost]')->text());

        $client->submit($card->filter('form')->form());
        self::assertResponseRedirects('/fleets', 303);
        $crawler = $client->followRedirect();

        self::assertCount(1, $crawler->filter('[data-flash="success"]'));
        self::assertCount(1, $crawler->filter(sprintf('[data-ship="%s"][data-state="repairing"]', $ship->getId())));
        self::assertCount(0, $crawler->filter('[data-repair-ship]'));
    }
}
