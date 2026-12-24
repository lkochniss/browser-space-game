<?php

declare(strict_types=1);

namespace App\Tests\Common\Service;

use App\Common\Exception\InvalidTimeAdvanceException;
use App\Common\Interface\ClockInterface;
use App\Common\Model\WorldClock;
use App\Common\Service\AdjustableClock;
use App\Common\Service\StoredClock;
use App\Demo\Service\DemoSession;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Integration\IntegrationTestCase;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * T-199: gespeicherte Weltuhr. Eine zweite StoredClock-Instanz steht für einen Neustart.
 */
final class StoredClockTest extends IntegrationTestCase
{
    private const REAL_NOW = '2030-01-01 00:00:00 UTC';

    public function test_offset_is_zero_without_a_stored_row(): void
    {
        self::assertNow(self::REAL_NOW, $this->clock());
    }

    public function test_offset_survives_a_restart_on_a_database_file(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'world_clock_');
        try {
            $first = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $path]);
            $first->executeStatement(
                'CREATE TABLE world_clock (id INTEGER PRIMARY KEY, offset_seconds BIGINT NOT NULL DEFAULT 0)',
            );
            $this->clock(connection: $first)->advanceSeconds(3600);
            $first->close();

            // Neustart: neue Verbindung, neue Instanz, die echte Zeit ist 10 Minuten weiter.
            $second = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $path]);
            self::assertNow('2030-01-01 01:10:00 UTC', $this->clock('2030-01-01 00:10:00 UTC', $second));
            $second->close();
        } finally {
            unlink($path);
        }
    }

    public function test_offset_accumulates_across_instances_without_caching(): void
    {
        $console = $this->clock();
        $web = $this->clock();

        $console->advanceSeconds(3600);
        self::assertNow('2030-01-01 01:00:00 UTC', $web);
        $web->advanceSeconds(100);

        self::assertNow('2030-01-01 01:01:40 UTC', $console);
        self::assertSame(3700, $this->storedOffset());
    }

    public function test_demo_reset_sets_the_offset_back_to_zero(): void
    {
        $this->clock()->advanceSeconds(3600);

        self::getContainer()->get(DemoSession::class)->reset();

        self::assertNow(self::REAL_NOW, $this->clock());
    }

    #[DataProvider('nonPositiveSeconds')]
    public function test_non_positive_advance_is_rejected_without_creating_a_row(int $seconds): void
    {
        $this->assertRejected($this->clock(), $seconds, 'mindestens 1 Sekunde');

        self::assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM world_clock'));
    }

    #[DataProvider('nonPositiveSeconds')]
    public function test_non_positive_advance_keeps_the_stored_offset(int $seconds): void
    {
        $this->clock()->advanceSeconds(5000);

        $this->assertRejected($this->clock(), $seconds, 'mindestens 1 Sekunde');

        self::assertSame(5000, $this->storedOffset());
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function nonPositiveSeconds(): iterable
    {
        yield 'zero' => [0];
        yield 'minus one' => [-1];
        yield 'minus one hour' => [-3600];
    }

    public function test_int_max_is_too_far_and_stores_nothing(): void
    {
        $this->assertRejected($this->clock(), PHP_INT_MAX, 'zu weit');

        self::assertSame(0, (int) $this->connection()->fetchOne('SELECT COUNT(*) FROM world_clock'));
    }

    public function test_int_max_keeps_the_stored_offset(): void
    {
        $this->clock()->advanceSeconds(5000);

        $this->assertRejected($this->clock(), PHP_INT_MAX, 'zu weit');

        self::assertSame(5000, $this->storedOffset());
    }

    public function test_limit_is_the_year_9000_including_the_stored_offset(): void
    {
        $clock = $this->clock('8999-12-31 23:59:00 UTC');
        $clock->advanceSeconds(30);

        // 31 Sekunden wären ohne den gespeicherten Offset noch erlaubt.
        $this->assertRejected($clock, 31, 'zu weit');
        $clock->advanceSeconds(30);

        self::assertNow('9000-01-01 00:00:00 UTC', $clock);
    }

    public function test_missing_table_means_offset_zero(): void
    {
        $this->connection()->executeStatement('DROP TABLE world_clock');

        self::assertNow(self::REAL_NOW, $this->clock());
    }

    public function test_find_player_adds_the_missing_table_without_touching_the_player(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $player = $session->getOrCreatePlayer();
        $id = (string) $player->getId();
        // Abweichung vom Startwert: ein Reset würde wieder 3000 liefern.
        $player->getPlanets()->first()->getResource(ResourceType::IRON_ORE)->setAmount(7);
        $this->em->flush();
        $this->em->clear();
        $this->connection()->executeStatement('DROP TABLE world_clock');

        $found = $session->findPlayer();

        self::assertSame($id, (string) $found?->getId());
        self::assertSame(7, $found->getPlanets()->first()->getResource(ResourceType::IRON_ORE)->getAmount());
        self::assertTrue($this->connection()->createSchemaManager()->tablesExist(['world_clock']));
        self::assertNow(self::REAL_NOW, $this->clock());
        $this->clock()->advanceSeconds(60);
        self::assertSame(60, $this->storedOffset());
    }

    public function test_find_player_keeps_an_existing_offset(): void
    {
        $session = self::getContainer()->get(DemoSession::class);
        $session->getOrCreatePlayer();
        $this->clock()->advanceSeconds(500);

        $session->findPlayer();

        self::assertSame(500, $this->storedOffset());
    }

    private function clock(string $realNow = self::REAL_NOW, ?Connection $connection = null): StoredClock
    {
        $real = new AdjustableClock(new DateTimeImmutable($realNow));

        return new StoredClock($connection ?? $this->connection(), $real);
    }

    private function connection(): Connection
    {
        return $this->em->getConnection();
    }

    private function storedOffset(): int
    {
        return (int) $this->connection()->fetchOne(
            'SELECT offset_seconds FROM world_clock WHERE id = ?',
            [WorldClock::ID],
        );
    }

    private function assertRejected(StoredClock $clock, int $seconds, string $message): void
    {
        try {
            $clock->advanceSeconds($seconds);
            self::fail('InvalidTimeAdvanceException expected');
        } catch (InvalidTimeAdvanceException $e) {
            self::assertStringContainsString($message, $e->getMessage());
        }
    }

    private static function assertNow(string $expected, ClockInterface $clock): void
    {
        self::assertSame((new DateTimeImmutable($expected))->getTimestamp(), $clock->now()->getTimestamp());
    }
}
