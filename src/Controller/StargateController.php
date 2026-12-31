<?php

declare(strict_types=1);

namespace App\Controller;

use App\Common\Interface\CommandBusInterface;
use App\Common\Interface\CommandInterface;
use App\Common\Service\CsrfTokens;
use App\Common\Service\DiscardChanges;
use App\Demo\Service\DemoSession;
use App\GameState\Service\RefusalText;
use App\GameState\Service\StargateOverviewService;
use App\Player\Model\Player;
use App\Stargate\Command\SetStargatePausedCommand;
use App\Stargate\Command\StartStargateStageCommand;
use DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Throwable;

/** T-279: Das Sternentor, mit denselben Commands wie die Konsole. */
#[Route('/stargate')]
final class StargateController extends AbstractController
{
    public function __construct(
        private readonly DemoSession $demoSession,
        private readonly CommandBusInterface $bus,
        private readonly CsrfTokens $csrfTokens,
        private readonly DiscardChanges $discardChanges,
        private readonly RefusalText $refusals,
        private readonly StargateOverviewService $overview,
    ) {
    }

    #[Route('', name: 'stargate', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('stargate/index.html.twig', [
            'stages' => $this->overview->stages($this->demoSession->getOrCreatePlayer()),
            'csrfToken' => $this->csrfTokens->get(),
        ]);
    }

    #[Route('/stages/{stage}/start', name: 'stargate_start', requirements: ['stage' => '\d{1,4}'], methods: ['POST'])]
    public function start(Request $request, int $stage): Response
    {
        return $this->run(
            new StartStargateStageCommand($this->player($request)->getId(), $stage),
            sprintf('Stufe %d begonnen. Ab dem nächsten Tick nimmt das Sternentor die Güter von deinem Heimatplaneten.', $stage),
        );
    }

    #[Route('/pause', name: 'stargate_pause', methods: ['POST'])]
    public function pause(Request $request): Response
    {
        return $this->run(
            new SetStargatePausedCommand($this->player($request)->getId(), true),
            'Sternentor pausiert. Was schon eingeliefert ist, bleibt.',
        );
    }

    #[Route('/resume', name: 'stargate_resume', methods: ['POST'])]
    public function resume(Request $request): Response
    {
        return $this->run(
            new SetStargatePausedCommand($this->player($request)->getId(), false),
            'Sternentor fortgesetzt. Ab dem nächsten Tick nimmt es wieder Güter.',
        );
    }

    private function run(CommandInterface $command, string $success): Response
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

        return $this->redirectToRoute('stargate', status: Response::HTTP_SEE_OTHER);
    }

    private function player(Request $request): Player
    {
        if (!$this->csrfTokens->isValid($request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Ungültiges oder fehlendes CSRF-Token.');
        }

        return $this->demoSession->findPlayer() ?? throw $this->createNotFoundException('Kein Spielstand.');
    }
}
