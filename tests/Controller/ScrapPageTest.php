<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Building\ValueObject\BuildingType;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use App\POI\Model\DebrisField;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Battle\NestWorld;
use App\Tests\Governor\GovernedColonies;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** T-396: Vom Kampf bis zum Rohstoff nur mit den Formularen der Seiten. */
final class ScrapPageTest extends WebTestCase
{
    use GovernedColonies;
    use NestWorld;

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    public function test_scrap_goes_from_the_battle_to_the_recycling_plant(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $player = self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $home = $player->getPlanets()->first();
        $home->getPopulation()->grow(200);
        $this->built($home, BuildingType::SPACEPORT);
        $this->built($home, BuildingType::RECYCLING_PLANT, 5);
        foreach ($home->getResources() as $resource) {
            $resource->setAmount(0);
        }
        foreach (Ship::TANK_RESOURCES as $type) {
            $home->ensureResource($type)->setAmount(1000);
        }
        $salvager = new Ship(ShipId::generate(), ShipType::SALVAGE, 0, 0, 0, 0, 500);
        $salvager->setPlanet($home);
        $this->em->persist($salvager);
        $this->fleetAt($player, $home);
        $before = array_map(static fn (DebrisField $f): string => (string) $f->getId(), $this->em->getRepository(DebrisField::class)->findAll());
        $homeId = $home->getId();
        $ship = (string) $salvager->getId();

        $this->submit('/galaxy', '[data-attack-form]');
        $this->em->clear();
        $field = array_values(array_filter(
            $this->em->getRepository(DebrisField::class)->findAll(),
            static fn (DebrisField $f): bool => !in_array((string) $f->getId(), $before, true),
        ))[0];
        $fieldId = (string) $field->getId();
        self::assertStringContainsString(
            '300 Eisenbarren, 100 Stahl, 30 Trümmer (gering), 5 Trümmer (mittel)',
            $this->client->request('GET', '/galaxy')->filter(sprintf('[data-field="%s"]', $fieldId))->text(),
        );

        $shares = array_fill_keys(array_keys($home->getBulkShares()), '0');
        $shares = ['iron_ore' => '30', 'coal' => '30', 'copper_ore' => '30', 'debris_low' => '10'] + $shares;
        $this->submit('/', '[data-shares] form', array_combine(
            array_map(static fn (string $value): string => sprintf('shares[%s]', $value), array_keys($shares)),
            array_values($shares),
        ));
        $this->submit('/fleets', sprintf('[data-salvage-ship="%s"] [data-salvage-start]', $ship), ['target' => $fieldId . ':debris_low']);
        $this->advance('1h');
        $form = $this->client->request('GET', '/fleets')->filter(sprintf('[data-cargo-form="%s"]', $ship))->selectButton('Entladen')->form();
        $this->client->submit($form, ['resource' => 'debris_low', 'amount' => '30']);
        $this->assertDone();

        self::assertSame('30', $this->client->request('GET', '/')->filter('[data-resource="debris_low"] [data-amount]')->text());

        $this->advance('1h');
        $this->em->clear();
        $home = $this->em->find(Planet::class, $homeId);
        self::assertSame(0, $home->getResourceAmount(ResourceType::DEBRIS_LOW));
        self::assertGreaterThan(0, $home->getResourceAmount(ResourceType::COPPER_ORE) + $home->getResourceAmount(ResourceType::COAL));
    }

    /** @param array<string, string> $values */
    private function submit(string $page, string $form, array $values = []): void
    {
        $this->client->submit($this->client->request('GET', $page)->filter($form)->form(), $values);
        $this->assertDone();
    }

    private function advance(string $step): void
    {
        $token = $this->client->request('GET', '/')->filter('[data-time-advance] input[name="_token"]')->attr('value');
        $this->client->request('POST', '/time', ['_token' => $token, 'step' => $step]);
        self::assertResponseStatusCodeSame(303);
    }

    private function assertDone(): Crawler
    {
        self::assertResponseStatusCodeSame(303);
        $crawler = $this->client->followRedirect();
        self::assertCount(0, $crawler->filter('[data-flash="error"]'));

        return $crawler;
    }
}
