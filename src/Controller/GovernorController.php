<?php

declare(strict_types=1);

namespace App\Controller;

use App\Common\Interface\ClockInterface;
use App\Common\Interface\CommandBusInterface;
use App\Common\Interface\CommandInterface;
use App\Common\Service\CsrfTokens;
use App\Common\Service\DiscardChanges;
use App\Crew\Command\StartCrewTrainingCommand;
use App\Crew\Repository\CrewRepository;
use App\Crew\ValueObject\CrewId;
use App\Crew\ValueObject\CrewType;
use App\Demo\Service\DemoSession;
use App\GameState\Service\GovernorOverviewService;
use App\GameState\Service\RefusalText;
use App\GameState\ValueObject\ObjectLabel;
use App\Governor\Command\AssignGovernorCommand;
use App\Governor\Command\ClearGovernorTaskCommand;
use App\Governor\Command\RecallGovernorCommand;
use App\Governor\Command\SetGovernorTaskCommand;
use App\Governor\Model\GovernorPost;
use App\Governor\Repository\GovernorPostRepository;
use App\Planet\Model\Planet;
use App\Player\Model\Player;
use App\Resource\ValueObject\ResourceType;
use DomainException;
use Ramsey\Uuid\Uuid;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Throwable;

/**
 * T-348: Der Kader, und Gouverneure ausbilden, einsetzen und abberufen. T-349: Ihre Aufgaben. T-074: Captains ausbilden. Fremde und unbekannte IDs ergeben 404.
 */
final class GovernorController extends AbstractController
{
    public function __construct(
        private readonly DemoSession $demoSession,
        private readonly CommandBusInterface $bus,
        private readonly CsrfTokens $csrfTokens,
        private readonly DiscardChanges $discardChanges,
        private readonly RefusalText $refusals,
        private readonly GovernorOverviewService $overview,
        private readonly CrewRepository $crew,
        private readonly GovernorPostRepository $posts,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('/crew', name: 'crew', methods: ['GET'])]
    public function index(): Response
    {
        $player = $this->demoSession->getOrCreatePlayer();
        $members = $this->overview->crew($player);

        return $this->render('crew/index.html.twig', [
            'members' => $members,
            'cap' => $player->getCrewCap($this->clock->now()),
            'trainingBlocker' => $this->overview->trainingBlocker($player),
            'trainingDuration' => $this->overview->trainingDuration($player, CrewType::GOVERNOR),
            'captainDuration' => $this->overview->trainingDuration($player, CrewType::CAPTAIN),
            'csrfToken' => $this->csrfTokens->get(),
        ]);
    }

    #[Route('/crew/governors', name: 'governor_train', methods: ['POST'])]
    public function train(Request $request): Response
    {
        $player = $this->player($request);

        return $this->run(new StartCrewTrainingCommand($player->getId(), CrewType::GOVERNOR), 'Ausbildung zum Gouverneur gestartet.', 'crew');
    }

    #[Route('/crew/captains', name: 'captain_train', methods: ['POST'])]
    public function trainCaptain(Request $request): Response
    {
        $player = $this->player($request);

        return $this->run(new StartCrewTrainingCommand($player->getId(), CrewType::CAPTAIN), 'Ausbildung zum Captain gestartet.', 'crew');
    }

    #[Route('/planets/{planetId}/governor', name: 'governor_assign', requirements: ['planetId' => Requirement::UUID], methods: ['POST'])]
    public function assign(Request $request, string $planetId): Response
    {
        $player = $this->player($request);
        $planet = $this->ownPlanet($player, $planetId);
        $id = $request->request->getString('governor');
        $governor = Uuid::isValid($id) ? $this->crew->find(new CrewId($id)) : null;
        if ($governor?->getOwner()->getId()->equals($player->getId()) !== true) {
            throw $this->createNotFoundException('Gouverneur nicht gefunden.');
        }

        return $this->run(
            new AssignGovernorCommand($player->getId(), $governor->getId(), $planet->getId()),
            sprintf('%s kümmert sich ab dem nächsten Tick um %s.', ObjectLabel::crew($governor), ObjectLabel::planet($planet)),
        );
    }

    #[Route('/planets/{planetId}/governor/recall', name: 'governor_recall', requirements: ['planetId' => Requirement::UUID], methods: ['POST'])]
    public function recall(Request $request, string $planetId): Response
    {
        $player = $this->player($request);
        $post = $this->postOn($player, $planetId);

        return $this->run(
            new RecallGovernorCommand($player->getId(), $post->getGovernor()->getId()),
            sprintf('%s ist abberufen und wieder frei. Sein laufender Bau und seine Handelsrouten bleiben, eine Aufgabe ist gelöscht.', ObjectLabel::crew($post->getGovernor())),
        );
    }

    #[Route('/planets/{planetId}/governor/task', name: 'governor_task', requirements: ['planetId' => Requirement::UUID], methods: ['POST'])]
    public function task(Request $request, string $planetId): Response
    {
        $player = $this->player($request);
        $post = $this->postOn($player, $planetId);
        $target = $this->ownPlanet($player, $request->request->getString('target'));
        $resource = ResourceType::tryFrom($request->request->getString('resource')) ?? throw new BadRequestHttpException('Unbekannter Rohstoff.');
        // Was keine ganze Zahl ist, lehnt die Aufgabe als Menge ab.
        $perDay = filter_var(trim($request->request->getString('per_day')), FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE) ?? 0;

        return $this->run(
            new SetGovernorTaskCommand($player->getId(), $post->getGovernor()->getId(), $target->getId(), $resource, $perDay),
            sprintf('Aufgabe gespeichert: je Tag %d %s nach %s. Er beginnt mit dem nächsten Tick.', $perDay, $resource->getLabel(), ObjectLabel::planet($target)),
        );
    }

    #[Route('/planets/{planetId}/governor/task/delete', name: 'governor_task_delete', requirements: ['planetId' => Requirement::UUID], methods: ['POST'])]
    public function deleteTask(Request $request, string $planetId): Response
    {
        $player = $this->player($request);

        return $this->run(
            new ClearGovernorTaskCommand($player->getId(), $this->postOn($player, $planetId)->getGovernor()->getId()),
            'Aufgabe gelöscht. Ist sein Schiff noch unterwegs, fliegt es nach Hause und ist dann frei.',
        );
    }

    private function postOn(Player $player, string $planetId): GovernorPost
    {
        return $this->posts->findByPlanet($this->ownPlanet($player, $planetId))
            ?? throw $this->createNotFoundException('Dieser Planet hat keinen Gouverneur.');
    }

    private function run(CommandInterface $command, string $success, string $route = 'home'): Response
    {
        try {
            $this->bus->dispatch($command);
            $this->addFlash('success', $success);
        } catch (DomainException $e) {
            $this->discardChanges->__invoke();
            $this->addFlash('error', $this->refusals->for($e));
        } catch (Throwable $e) {
            $this->discardChanges->__invoke();

            throw $e;
        }

        return $this->redirectToRoute($route, status: Response::HTTP_SEE_OTHER);
    }

    private function player(Request $request): Player
    {
        if (!$this->csrfTokens->isValid($request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Ungültiges oder fehlendes CSRF-Token.');
        }

        return $this->demoSession->findPlayer() ?? throw $this->createNotFoundException('Kein Spielstand.');
    }

    private function ownPlanet(Player $player, string $id): Planet
    {
        foreach ($player->getPlanets() as $planet) {
            if ((string) $planet->getId() === $id) {
                return $planet;
            }
        }

        throw $this->createNotFoundException('Planet nicht gefunden.');
    }
}
