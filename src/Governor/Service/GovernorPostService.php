<?php

declare(strict_types=1);

namespace App\Governor\Service;

use App\Common\Interface\ClockInterface;
use App\Crew\Exception\CrewNotFoundException;
use App\Crew\Exception\CrewNotIdleException;
use App\Crew\Model\Crew;
use App\Crew\Repository\CrewRepository;
use App\Crew\ValueObject\CrewId;
use App\Crew\ValueObject\CrewStatus;
use App\Crew\ValueObject\CrewType;
use App\Governor\Exception\GovernorPostRefusedException;
use App\Governor\Model\GovernorPost;
use App\Governor\Repository\GovernorPostRepository;
use App\Governor\ValueObject\GovernorPostId;
use App\Governor\ValueObject\GovernorPostRefusal;
use App\Planet\Exception\PlanetNotFoundException;
use App\Planet\Repository\PlanetRepository;
use App\Planet\ValueObject\PlanetId;
use App\Player\ValueObject\PlayerId;
use Doctrine\ORM\EntityManagerInterface;

/** T-348: Gouverneure einsetzen und abberufen. Höchstens einer je Kolonie, keiner auf der Heimat (Ticket 254). */
readonly class GovernorPostService
{
    public function __construct(
        private EntityManagerInterface $em,
        private CrewRepository $crew,
        private PlanetRepository $planets,
        private GovernorPostRepository $posts,
        private ClockInterface $clock,
    ) {
    }

    public function appoint(PlayerId $playerId, CrewId $governorId, PlanetId $planetId): GovernorPost
    {
        $governor = $this->governor($playerId, $governorId);
        if ($governor->getStatus() !== CrewStatus::IDLE) {
            throw new CrewNotIdleException($governor);
        }
        $planet = $this->planets->find($planetId);
        if ($planet?->getPlayer()?->getId()->equals($playerId) !== true) {
            throw new PlanetNotFoundException($planetId);
        }
        if ($planet->isHomePlanet()) {
            throw new GovernorPostRefusedException(GovernorPostRefusal::HOME_PLANET);
        }
        if ($this->posts->findByPlanet($planet) !== null) {
            throw new GovernorPostRefusedException(GovernorPostRefusal::PLANET_TAKEN);
        }

        $governor->takeOffice();
        $post = new GovernorPost(GovernorPostId::generate(), $governor, $planet, $this->clock->now());
        $this->em->persist($post);
        $this->em->flush();

        return $post;
    }

    public function recall(PlayerId $playerId, CrewId $governorId): Crew
    {
        $post = $this->postOf($playerId, $governorId);
        $governor = $post->getGovernor();

        $governor->unassign();
        $this->em->remove($post);
        $this->em->flush();

        return $governor;
    }

    /** T-349: Das Amt dieses Gouverneurs. */
    public function postOf(PlayerId $playerId, CrewId $governorId): GovernorPost
    {
        return $this->posts->findByGovernor($this->governor($playerId, $governorId))
            ?? throw new GovernorPostRefusedException(GovernorPostRefusal::NOT_IN_OFFICE);
    }

    private function governor(PlayerId $playerId, CrewId $id): Crew
    {
        $crew = $this->crew->find($id);
        if ($crew === null || !$crew->getOwner()->getId()->equals($playerId)) {
            throw new CrewNotFoundException($id);
        }
        if ($crew->getType() !== CrewType::GOVERNOR) {
            throw new GovernorPostRefusedException(GovernorPostRefusal::NOT_A_GOVERNOR);
        }

        return $crew;
    }
}
