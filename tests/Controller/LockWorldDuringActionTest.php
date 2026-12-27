<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

/** T-044: Ändernde Anfragen halten die Weltsperre, bevor der Controller lädt, und geben sie immer wieder frei. */
final class LockWorldDuringActionTest extends WebTestCase
{
    private KernelBrowser $client;

    /** @var list<bool> */
    private array $locked = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        self::getContainer()->get('event_dispatcher')->addListener(
            KernelEvents::CONTROLLER_ARGUMENTS,
            fn (ControllerArgumentsEvent $e) => $e->isMainRequest() ? $this->locked[] = $this->connection()->isTransactionActive() : null,
        );
        $this->client->request('GET', '/');
        $this->locked = [];
    }

    public function test_reading_does_not_lock(): void
    {
        foreach (['/', '/research', '/fleets', '/galaxy', '/trade'] as $page) {
            $this->client->request('GET', $page);
            self::assertResponseIsSuccessful();
        }

        self::assertSame([false, false, false, false, false], $this->locked);
        self::assertFalse($this->connection()->isTransactionActive());
    }

    /** @return iterable<string, array{array<string, string>, bool, int}> */
    public static function actions(): iterable
    {
        yield 'Erfolg' => [['step' => '15min'], true, 303];
        yield 'falsche Eingabe' => [['step' => 'nie'], true, 400];
        yield 'kein Token' => [['step' => '15min'], false, 403];
    }

    /** @param array<string, string> $data */
    #[DataProvider('actions')]
    public function test_an_action_is_locked_and_frees_the_world_afterwards(array $data, bool $token, int $status): void
    {
        if ($token) {
            $data['_token'] = (string) $this->client->getCrawler()->filter('[data-time-advance] input[name="_token"]')->attr('value');
        }

        $this->client->request('POST', '/time', $data);

        self::assertResponseStatusCodeSame($status);
        self::assertSame([true], $this->locked);
        self::assertFalse($this->connection()->isTransactionActive());
    }

    public function test_the_world_is_free_after_an_uncaught_error(): void
    {
        $this->client->catchExceptions(false);
        try {
            $this->client->request('POST', '/time', ['step' => '15min']);
            self::fail('Ohne Token muss die Anfrage scheitern.');
        } catch (AccessDeniedHttpException) {
        }

        self::assertSame([true], $this->locked);
        self::assertFalse($this->connection()->isTransactionActive());
    }

    private function connection(): Connection
    {
        return self::getContainer()->get(Connection::class);
    }
}
