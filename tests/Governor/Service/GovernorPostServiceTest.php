<?php

declare(strict_types=1);

namespace App\Tests\Governor\Service;

use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Crew\Command\AssignCrewCommand;
use App\Crew\Command\BoostCrewCommand;
use App\Crew\Command\StartCrewTrainingCommand;
use App\Crew\Command\UnassignCrewCommand;
use App\Crew\Exception\CrewCapReachedException;
use App\Crew\Exception\CrewNotFoundException;
use App\Crew\Exception\CrewNotIdleException;
use App\Crew\Exception\MissingAcademyException;
use App\Crew\Exception\NotACaptainException;
use App\Crew\Model\Crew;
use App\Crew\ValueObject\CrewStatus;
use App\Crew\ValueObject\CrewType;
use App\Demo\Service\DemoSession;
use App\Governor\Command\AssignGovernorCommand;
use App\Governor\Command\RecallGovernorCommand;
use App\Governor\Exception\GovernorPostRefusedException;
use App\Governor\Model\GovernorPost;
use App\Governor\ValueObject\GovernorPostRefusal;
use App\Planet\Exception\PlanetNotFoundException;
use App\Planet\Model\Planet;
use App\Planet\ValueObject\PlanetId;
use App\Player\Model\Player;
use App\Player\ValueObject\PlayerId;
use App\Ship\Model\Ship;
use App\Ship\ValueObject\ShipId;
use App\Ship\ValueObject\ShipType;
use App\Tests\Governor\GovernedColonies;
use App\Tests\Integration\IntegrationTestCase;
use App\Tick\Service\TimeAdvanceService;
use DateTimeImmutable;

/** T-348: Gouverneure ausbilden, einsetzen und abberufen. */
final class GovernorPostServiceTest extends IntegrationTestCase
{
    use GovernedColonies;

    private CommandBusInterface $bus;
    private Player $player;
    private Planet $home;

    protected function setUp(): void
    {
        parent::setUp();
        self::getContainer()->get(AdjustableClock::class)->reset(new DateTimeImmutable('2030-01-01 12:00:00'));
        $this->bus = self::getContainer()->get(CommandBusInterface::class);
        $this->player = self::getContainer()->get(DemoSession::class)->reset();
        $this->home = $this->player->getPlanets()->first();
    }

    public function test_training_needs_an_academy_and_a_free_place_and_takes_longer_with_each_governor(): void
    {
        $train = fn (): Crew => $this->bus->dispatch(new StartCrewTrainingCommand($this->player->getId(), CrewType::GOVERNOR));
        $this->assertRefused(MissingAcademyException::class, $train);
        $this->home->getPopulation()->setCap(1000);
        $this->home->getPopulation()->grow(500);
        $this->built($this->home, BuildingType::ACADEMY);
        $this->assertRefused(CrewCapReachedException::class, $train);
        $this->built($this->home, BuildingType::OFFICER_QUARTERS);

        $first = $train();
        $second = $train();

        self::assertSame([CrewType::GOVERNOR, CrewStatus::TRAINING], [$first->getType(), $first->getStatus()]);
        self::assertSame(['13:00', '14:00'], [$first->getTrainingFinishedAt()->format('H:i'), $second->getTrainingFinishedAt()->format('H:i')]);
        self::getContainer()->get(TimeAdvanceService::class)->advance($this->player->getId(), 3600);
        self::assertSame([CrewStatus::IDLE, CrewStatus::TRAINING], [$this->fresh($first)->getStatus(), $this->fresh($second)->getStatus()]);
    }

    public function test_a_governor_takes_a_colony_and_is_free_again_after_the_recall(): void
    {
        $colony = $this->colony($this->player);
        $post = $this->govern($colony);
        self::assertSame(CrewStatus::ASSIGNED, $post->getGovernor()->getStatus());
        self::assertSame($colony, $post->getPlanet());

        $governor = $this->bus->dispatch(new RecallGovernorCommand($this->player->getId(), $post->getGovernor()->getId()));

        self::assertSame(CrewStatus::IDLE, $governor->getStatus());
        self::assertSame([], $this->em->getRepository(GovernorPost::class)->findAll());
        $other = $this->colony($this->player);
        self::assertSame($other, $this->bus->dispatch(new AssignGovernorCommand($this->player->getId(), $governor->getId(), $other->getId()))->getPlanet());
    }

    public function test_the_home_planet_is_refused(): void
    {
        $governor = $this->governor($this->player);

        $this->assertPostRefused(GovernorPostRefusal::HOME_PLANET, $governor, $this->home->getId());
        self::assertSame(CrewStatus::IDLE, $governor->getStatus());
    }

    public function test_one_governor_per_colony_and_one_colony_per_governor(): void
    {
        $colony = $this->colony($this->player);
        $busy = $this->govern($colony)->getGovernor();

        $this->assertPostRefused(GovernorPostRefusal::PLANET_TAKEN, $this->governor($this->player), $colony->getId());
        $this->assertRefused(CrewNotIdleException::class, fn () => $this->assign($busy, $this->colony($this->player)->getId()));
    }

    public function test_foreign_planets_and_governors_are_unknown(): void
    {
        $other = new Player(PlayerId::generate());
        $free = Planet::generatePlanet(PlanetId::generate());
        $this->em->persist($other);
        $this->em->persist($free);
        $this->em->flush();

        $this->assertRefused(PlanetNotFoundException::class, fn () => $this->assign($this->governor($this->player), $free->getId()));
        $colony = $this->colony($this->player);
        $this->assertRefused(CrewNotFoundException::class, fn () => $this->assign($this->governor($other), $colony->getId()));
    }

    public function test_captains_and_governors_do_not_swap_jobs(): void
    {
        $captain = Crew::startTraining($this->player, CrewType::CAPTAIN, new DateTimeImmutable('2030-01-01'));
        $captain->completeTraining();
        $ship = new Ship(ShipId::generate(), ShipType::TRANSPORT_SMALL, 0);
        $ship->setPlanet($this->home);
        $this->em->persist($captain);
        $this->em->persist($ship);
        $governor = $this->governor($this->player);

        $this->assertPostRefused(GovernorPostRefusal::NOT_A_GOVERNOR, $captain, $this->colony($this->player)->getId());
        $this->assertRefused(NotACaptainException::class, fn () => $this->bus->dispatch(new AssignCrewCommand($governor->getId(), $ship->getId())));
        $this->assertRefused(NotACaptainException::class, fn () => $this->bus->dispatch(new BoostCrewCommand($governor->getId())));
        // Sonst bliebe sein Amt ohne ihn stehen.
        $this->assertRefused(NotACaptainException::class, fn () => $this->bus->dispatch(new UnassignCrewCommand($governor->getId())));
        try {
            $this->bus->dispatch(new RecallGovernorCommand($this->player->getId(), $governor->getId()));
            self::fail('Ein freier Gouverneur lässt sich nicht abberufen.');
        } catch (GovernorPostRefusedException $e) {
            self::assertSame(GovernorPostRefusal::NOT_IN_OFFICE, $e->refusal);
        }
    }

    private function assign(Crew $governor, PlanetId $planet): GovernorPost
    {
        return $this->bus->dispatch(new AssignGovernorCommand($this->player->getId(), $governor->getId(), $planet));
    }

    private function assertPostRefused(GovernorPostRefusal $refusal, Crew $governor, PlanetId $planet): void
    {
        try {
            $this->assign($governor, $planet);
            self::fail('Nicht abgelehnt.');
        } catch (GovernorPostRefusedException $e) {
            self::assertSame($refusal, $e->refusal);
        }
    }

    /** @param class-string<\DomainException> $class */
    private function assertRefused(string $class, callable $action): void
    {
        try {
            $action();
            self::fail($class . ' erwartet.');
        } catch (\DomainException $e) {
            self::assertInstanceOf($class, $e);
        }
    }
}
