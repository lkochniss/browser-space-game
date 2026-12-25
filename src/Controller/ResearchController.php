<?php

declare(strict_types=1);

namespace App\Controller;

use App\Common\Interface\ClockInterface;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\CsrfTokens;
use App\Common\Service\DiscardChanges;
use App\Demo\Service\DemoSession;
use App\GameState\Service\RefusalText;
use App\GameState\Service\ResearchOptionService;
use App\Player\Model\Player;
use App\Research\Command\QueueResearchCommand;
use App\Research\Command\RemoveQueuedResearchCommand;
use App\Research\Command\StartResearchCommand;
use App\Research\Exception\InsufficientResearchResourcesException;
use App\Research\Service\ResearchTree;
use App\Research\ValueObject\ResearchId;
use Closure;
use DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Throwable;

/**
 * T-314: Forschungsseite mit Warteschlange, mit denselben Commands wie die Konsole.
 */
#[Route('/research')]
final class ResearchController extends AbstractController
{
    public function __construct(
        private readonly DemoSession $demoSession,
        private readonly CommandBusInterface $bus,
        private readonly CsrfTokens $csrfTokens,
        private readonly DiscardChanges $discardChanges,
        private readonly RefusalText $refusals,
        private readonly ResearchTree $tree,
        private readonly ResearchOptionService $researchOptions,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('', name: 'research', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('research/index.html.twig', [
            'research' => $this->researchOptions->forPlayer($this->demoSession->getOrCreatePlayer()),
            'csrfToken' => $this->csrfTokens->get(),
        ]);
    }

    #[Route('/start', name: 'research_start', methods: ['POST'])]
    public function start(Request $request): Response
    {
        $player = $this->player($request);
        $slug = $this->slug($request);
        $name = $this->tree->get($slug)->name;
        // Vor dem Start gelesen: danach gilt schon die nächste Stufe.
        $cost = $this->researchOptions->startCost($player, $slug);

        return $this->run(function () use ($player, $slug, $name): string {
            $this->bus->dispatch(new StartResearchCommand($player->getId(), $slug));

            return sprintf('Forschung gestartet: %s.', $name);
        }, $player, $cost);
    }

    #[Route('/queue', name: 'research_queue', methods: ['POST'])]
    public function queue(Request $request): Response
    {
        $player = $this->player($request);
        $slug = $this->slug($request);

        return $this->run(function () use ($player, $slug): string {
            // Läuft nichts, startet der erste Eintrag gleich. Das muss nicht der neue sein.
            $started = $this->bus->dispatch(new QueueResearchCommand($player->getId(), $slug));

            return $started === null
                ? sprintf('Forschung vorgemerkt: %s.', $this->tree->get($slug)->name)
                : sprintf('Forschung gestartet: %s.', $this->tree->get($started->getNodeSlug())->name);
        });
    }

    #[Route('/queue/{entryId}/remove', name: 'research_unqueue', requirements: ['entryId' => Requirement::UUID], methods: ['POST'])]
    public function unqueue(Request $request, string $entryId): Response
    {
        $player = $this->player($request);

        return $this->run(function () use ($player, $entryId): string {
            $this->bus->dispatch(new RemoveQueuedResearchCommand($player->getId(), new ResearchId($entryId)));

            return 'Vormerkung entfernt.';
        });
    }

    /**
     * @param Closure(): string  $action führt das Command aus und liefert die Erfolgsmeldung
     * @param array<string, int> $cost   für Lagerplatz-Hinweise, wenn Rohstoffe fehlen
     */
    private function run(Closure $action, ?Player $player = null, array $cost = []): Response
    {
        try {
            $this->addFlash('success', $action());
        } catch (DomainException $e) {
            // Vor dem Verwerfen: die Hinweise brauchen die noch geladenen Planeten.
            $hints = $e instanceof InsufficientResearchResourcesException && $player !== null
                ? $this->researchOptions->storageHints($player, $cost, $this->clock->now())
                : [];
            $this->discardChanges->__invoke();
            $this->addFlash('error', implode(' ', [$this->refusals->for($e), ...$hints]));
        } catch (Throwable $e) {
            $this->discardChanges->__invoke();

            throw $e;
        }

        return $this->redirectToRoute('research', status: Response::HTTP_SEE_OTHER);
    }

    private function player(Request $request): Player
    {
        if (!$this->csrfTokens->isValid($request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Ungültiges oder fehlendes CSRF-Token.');
        }

        return $this->demoSession->findPlayer() ?? throw $this->createNotFoundException('Kein Spielstand.');
    }

    private function slug(Request $request): string
    {
        $slug = $request->request->getString('node');

        return $this->tree->has($slug) ? $slug : throw new BadRequestHttpException('Unbekannte Forschung.');
    }
}
