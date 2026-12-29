<?php

declare(strict_types=1);

namespace App\Tests\Governor\Service;

use App\Common\Interface\CommandBusInterface;
use App\Demo\Service\DemoSession;
use App\Governor\Command\ClearGovernorTaskCommand;
use App\Governor\Command\SetGovernorTaskCommand;
use App\Governor\Exception\GovernorPostRefusedException;
use App\Governor\Exception\GovernorTaskRefusedException;
use App\Governor\Model\GovernorPost;
use App\Governor\ValueObject\GovernorTask;
use App\Governor\ValueObject\GovernorTaskRefusal;
use App\Planet\Exception\PlanetNotFoundException;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Resource\ValueObject\ResourceType;
use App\Tests\Governor\GovernedColonies;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** T-349: Aufgaben anlegen, ändern und löschen. */
final class GovernorTaskServiceTest extends IntegrationTestCase
{
    use GovernedColonies;

    private Player $player;
    private Planet $home;
    private GovernorPost $post;

    protected function setUp(): void
    {
        parent::setUp();
        $this->player = self::getContainer()->get(DemoSession::class)->reset();
        $this->home = $this->player->getPlanets()->first();
        $this->post = $this->govern($this->colony($this->player));
    }

    public function test_a_task_is_stored_changed_and_cleared(): void
    {
        $this->set(ResourceType::IRON_ORE, 100);
        $first = $this->stored();
        self::assertSame([ResourceType::IRON_ORE, (string) $this->home->getId(), 100], [$first->resource, $first->targetPlanetId, $first->perDay]);

        $this->set(ResourceType::IRON_ORE, 250);
        self::assertSame([$first->id, 250], [$this->stored()->id, $this->stored()->perDay], 'nur die Menge: dieselbe Aufgabe');

        $this->set(ResourceType::COAL, 250);
        self::assertNotSame($first->id, $this->stored()->id, 'andere Ware: eine neue Aufgabe');

        $clear = new ClearGovernorTaskCommand($this->player->getId(), $this->post->getGovernor()->getId());
        $this->dispatch($clear);
        self::assertNull($this->stored());
        $this->dispatch($clear);
        self::assertNull($this->stored(), 'noch einmal löschen schadet nicht');
    }

    /** @return iterable<string, array{ResourceType, int, bool, GovernorTaskRefusal}> */
    public static function refusals(): iterable
    {
        yield 'eigener Planet' => [ResourceType::IRON_ORE, 100, true, GovernorTaskRefusal::SAME_PLANET];
        yield 'nichts' => [ResourceType::IRON_ORE, 0, false, GovernorTaskRefusal::INVALID_AMOUNT];
        yield 'negativ' => [ResourceType::IRON_ORE, -5, false, GovernorTaskRefusal::INVALID_AMOUNT];
        yield 'zu wenig' => [ResourceType::IRON_ORE, GovernorTask::MIN_PER_DAY - 1, false, GovernorTaskRefusal::INVALID_AMOUNT];
        yield 'zu viel' => [ResourceType::IRON_ORE, GovernorTask::MAX_PER_DAY + 1, false, GovernorTaskRefusal::INVALID_AMOUNT];
        yield 'Trümmer' => [ResourceType::DEBRIS_LOW, 100, false, GovernorTaskRefusal::NOT_PRODUCIBLE];
    }

    #[DataProvider('refusals')]
    public function test_a_refused_task_changes_nothing(ResourceType $resource, int $perDay, bool $isOwn, GovernorTaskRefusal $expected): void
    {
        $this->set(ResourceType::IRON_ORE, 77);
        try {
            $this->set($resource, $perDay, $isOwn ? $this->post->getPlanet()->getId() : null);
            self::fail('nicht abgelehnt');
        } catch (GovernorTaskRefusedException $e) {
            self::assertSame($expected, $e->refusal);
        }

        self::assertSame(77, $this->stored()->perDay);
    }

    public function test_a_planet_that_is_not_mine_is_not_found(): void
    {
        $free = $this->colony($this->player);
        $free->setPlayer(null);
        $this->em->flush();
        foreach ([$free->getId(), PlanetId::generate()] as $target) {
            try {
                $this->set(ResourceType::IRON_ORE, 100, $target);
                self::fail('nicht abgelehnt');
            } catch (PlanetNotFoundException) {
                self::assertNull($this->stored());
            }
        }
    }

    public function test_a_governor_without_a_planet_takes_no_task(): void
    {
        $idle = $this->governor($this->player);

        $this->expectException(GovernorPostRefusedException::class);
        $this->dispatch(new SetGovernorTaskCommand($this->player->getId(), $idle->getId(), $this->home->getId(), ResourceType::IRON_ORE, 100));
    }

    private function set(ResourceType $resource, int $perDay, ?PlanetId $target = null): void
    {
        $this->dispatch(new SetGovernorTaskCommand($this->player->getId(), $this->post->getGovernor()->getId(), $target ?? $this->home->getId(), $resource, $perDay));
    }

    private function dispatch(object $command): void
    {
        self::getContainer()->get(CommandBusInterface::class)->dispatch($command);
    }

    private function stored(): ?GovernorTask
    {
        $this->em->refresh($this->post);

        return $this->post->getTask();
    }
}
