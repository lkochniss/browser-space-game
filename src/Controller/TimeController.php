<?php

declare(strict_types=1);

namespace App\Controller;

use App\Common\Service\CsrfTokens;
use App\Common\Service\DiscardChanges;
use App\Demo\Service\DemoSession;
use App\GameState\Service\RefusalText;
use App\Resource\Service\StockLedger;
use App\Tick\Service\TimeAdvanceService;
use App\Tick\ValueObject\TimeAdvanceResult;
use App\Tick\ValueObject\TimeStep;
use DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Throwable;

/**
 * T-201: Zeit vorspulen im Web, mit demselben TimeAdvanceService wie die Konsole.
 * Je 15 Minuten läuft ein Tick (T-209), die Dauer kommt aus der festen Liste TimeStep.
 * Versorgungswarnungen zeigt die Statusseite nach dem Redirect an jedem Planeten.
 */
final class TimeController extends AbstractController
{
    public function __construct(
        private readonly DemoSession $demoSession,
        private readonly TimeAdvanceService $timeAdvance,
        private readonly CsrfTokens $csrfTokens,
        private readonly DiscardChanges $discardChanges,
        private readonly RefusalText $refusals,
        private readonly StockLedger $stock,
    ) {
    }

    #[Route('/time', name: 'time_advance', methods: ['POST'])]
    public function advance(Request $request): Response
    {
        if (!$this->csrfTokens->isValid($request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Ungültiges oder fehlendes CSRF-Token.');
        }
        $step = TimeStep::tryFrom($request->request->getString('step'))
            ?? throw new BadRequestHttpException('Unbekannter Zeitsprung.');
        $player = $this->demoSession->findPlayer() ?? throw $this->createNotFoundException('Kein Spielstand.');

        $planetNames = [];
        foreach ($player->getPlanets() as $planet) {
            $planetNames[(string) $planet->getId()] = $planet->getSolarSystem()?->getName() ?? 'Unbekanntes System';
        }

        try {
            $result = $this->timeAdvance->advance($player->getId(), $step->getSeconds());
            $this->addFlash('success', $this->summary($step, $result));
            if ($result->ticksPending > 0) {
                $this->addFlash('info', sprintf(
                    'Es stehen noch %d Ticks aus. Der Hintergrundlauf oder das nächste Vorspulen holt sie nach.',
                    $result->ticksPending,
                ));
            }
            foreach ($this->stock->pullOverflow() as $lost) {
                $this->addFlash('info', sprintf(
                    'Lager voll, Überschuss verfallen: %d %s (%s).',
                    $lost->amount,
                    $lost->resource->getLabel(),
                    $planetNames[(string) $lost->planetId] ?? 'Unbekanntes System',
                ));
            }
        } catch (DomainException $e) {
            $this->discard();
            $this->addFlash('error', $this->refusals->for($e));
        } catch (Throwable $e) {
            $this->discard();

            throw $e;
        }

        return $this->redirectToRoute('home', status: Response::HTTP_SEE_OTHER);
    }

    private function summary(TimeStep $step, TimeAdvanceResult $result): string
    {
        $events = array_filter([
            'Ticks' => $result->ticksProcessed,
            'Flotten angekommen' => $result->fleetsArrived,
            'Bergungen' => $result->salvagesProcessed,
            'Systeme entdeckt' => $result->systemsDiscovered,
            'Systeme erkundet' => $result->systemsExplored,
            'Forschungen fertig' => $result->researchCompleted,
            'Crew ausgebildet' => $result->crewTrained,
        ]);
        $parts = [sprintf('Vorgespult: %s.', $step->getLabel())];
        foreach ($events as $label => $count) {
            $parts[] = sprintf('%s: %d.', $label, $count);
        }

        return implode(' ', $parts);
    }

    private function discard(): void
    {
        // Gemerkter Überschuss gilt nach einem Fehler nicht.
        $this->stock->pullOverflow();
        $this->discardChanges->__invoke();
    }
}
