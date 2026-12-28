<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandInterface;
use App\Common\Service\CommandBus;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use App\Tests\Integration\CompletionFixture;
use ArrayObject;
use Psr\Container\ContainerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/** T-313: Ein Abriss wird zwischen Laden und Ausführen einer abgelehnten Bauaktion fällig. */
final class CompletionDuringActionTest extends WebTestCase
{
    use CompletionFixture;

    public function test_the_loss_is_reported_although_the_action_is_refused(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        /** @var ArrayObject<int, \Closure> $before läuft einmal direkt vor dem nächsten Command */
        $before = new ArrayObject();
        self::getContainer()->set(CommandBus::class, new readonly class (self::$kernel->getContainer(), $before) extends CommandBus {
            public function __construct(ContainerInterface $container, private ArrayObject $before)
            {
                parent::__construct($container);
            }

            public function dispatch(CommandInterface $command): mixed
            {
                foreach ($this->before->exchangeArray([]) as $callback) {
                    $callback();
                }

                return parent::dispatch($command);
            }
        });
        $this->startGame();
        $depot = $this->startDemolitionOfNew(BuildingType::DEPOT, StorageKind::BULK);
        $due = $depot->getDemolishAt();
        $this->home()->getResource(ResourceType::IRON_ORE)->setAmount(12000);
        $this->entities()->flush();
        $this->entities()->clear();
        $token = (string) $client->request('GET', '/')->filter('input[name="_token"]')->first()->attr('value');
        $url = sprintf('/planets/%s/buildings/%s/cancel', $this->home()->getId(), $depot->getId());
        $before->append(fn () => $this->advanceTo($due->modify('+1 second')));

        $client->request('POST', $url, ['_token' => $token]);
        self::assertCount(0, $before, 'Der Abriss wurde erst beim Command fällig.');
        $page = $client->followRedirect();

        self::assertCount(1, $page->filter('[data-flash="error"]'));
        $losses = array_filter(
            $page->filter('[data-flash="info"]')->each(static fn (Crawler $flash): string => $flash->text()),
            static fn (string $text): bool => str_contains($text, 'verfallen'),
        );
        self::assertNotEmpty($losses);
        self::assertSame(array_unique($losses), $losses);
    }
}
