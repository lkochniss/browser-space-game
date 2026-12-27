<?php

declare(strict_types=1);

namespace App\Tests\Tick\Service;

use App\Planet\Model\Planet;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Integration\CompletionFixture;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\WorldLock;
use DomainException;
use RuntimeException;

/** T-044: Eine Aktion rechnet nie auf Beständen von vor einem Tick. */
final class WorldLockTest extends IntegrationTestCase
{
    use CompletionFixture;

    private WorldLock $lock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startGame();
        $this->lock = self::getContainer()->get(WorldLock::class);
    }

    public function test_the_action_sees_what_another_process_booked_since_loading(): void
    {
        $home = $this->home();
        self::assertSame(600, $home->getResourceAmount(ResourceType::IRON_ORE));
        $this->ironBehindDoctrine(675);

        $this->lock->run(function () use ($home): void {
            $fresh = $this->em->find(Planet::class, $home->getId());
            self::assertSame(675, $fresh->getResourceAmount(ResourceType::IRON_ORE));
            $fresh->getResource(ResourceType::IRON_ORE)->setAmount(575);
            $this->em->flush();
        });

        self::assertFalse($this->em->getConnection()->isTransactionActive());
        self::assertSame(575, $this->storedAmounts()['iron_ore']);
    }

    public function test_the_return_value_comes_back_and_a_nested_call_keeps_the_lock(): void
    {
        $result = $this->lock->run(function (): string {
            $inner = $this->lock->run(static fn (): string => 'innen');
            self::assertTrue($this->em->getConnection()->isTransactionActive());

            return $inner;
        });

        self::assertSame('innen', $result);
        self::assertFalse($this->em->getConnection()->isTransactionActive());
    }

    public function test_after_a_refusal_the_lock_is_free_and_flushed_bookings_stay(): void
    {
        try {
            $this->lock->run(function (): void {
                $this->ironBehindDoctrine(500);

                throw new DomainException('abgelehnt');
            });
            self::fail('Die Ablehnung muss durchgereicht werden.');
        } catch (DomainException $e) {
            self::assertSame('abgelehnt', $e->getMessage());
        }

        self::assertFalse($this->em->getConnection()->isTransactionActive());
        self::assertSame(500, $this->storedAmounts()['iron_ore']);
    }

    public function test_a_rolled_back_inner_transaction_does_not_undo_the_rest(): void
    {
        try {
            $this->lock->run(function (): void {
                $this->ironBehindDoctrine(500);
                $this->em->wrapInTransaction(function (): void {
                    $this->ironBehindDoctrine(1);

                    throw new RuntimeException('Tick kaputt');
                });
            });
            self::fail('Der Fehler muss durchgereicht werden.');
        } catch (RuntimeException $e) {
            self::assertSame('Tick kaputt', $e->getMessage());
        }

        self::assertFalse($this->em->getConnection()->isTransactionActive());
        self::assertSame('500', (string) $this->em->getConnection()->fetchOne("SELECT amount FROM resources WHERE type = 'iron_ore' AND planet_id = (SELECT id FROM planets WHERE is_home_planet = 1)"));
    }

    public function test_a_save_without_the_tick_table_still_runs_the_action(): void
    {
        $this->em->getConnection()->executeStatement('DROP TABLE world_ticks');

        self::assertSame(1, $this->lock->run(static fn (): int => 1));
        self::assertFalse($this->em->getConnection()->isTransactionActive());
    }

    private function ironBehindDoctrine(int $amount): void
    {
        self::assertSame(1, $this->em->getConnection()->executeStatement(
            "UPDATE resources SET amount = ? WHERE type = 'iron_ore' AND planet_id = (SELECT id FROM planets WHERE is_home_planet = 1)",
            [$amount],
        ));
    }
}
