<?php

declare(strict_types=1);

namespace App\Controller;

use App\Common\Service\CsrfTokens;
use App\Demo\Service\DemoGoalChecker;
use App\Demo\Service\DemoSession;
use App\Demo\ValueObject\DemoGoal;
use App\GameState\Service\BuildOptionService;
use App\GameState\Service\GovernorOverviewService;
use App\GameState\Service\PlayerStatusService;
use App\GameState\ValueObject\ObjectLabel;
use App\Resource\ValueObject\StorageKind;
use App\Tick\ValueObject\TimeStep;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * T-034, T-045: Startseite der Web-Demo mit dem Status aller Planeten. Nutzt denselben
 * Spielstand und denselben Status-Service wie die Konsole.
 */
final class HomeController extends AbstractController
{
    #[Route('/', name: 'home', methods: ['GET'])]
    public function index(DemoSession $demoSession, PlayerStatusService $statusService, BuildOptionService $buildOptions, GovernorOverviewService $governors, CsrfTokens $csrfTokens, DemoGoalChecker $goalChecker): Response
    {
        $player = $demoSession->getOrCreatePlayer();

        $goals = $goalChecker->check($player);
        $open = array_values(array_filter($goals, static fn (DemoGoal $goal): bool => !$goal->completed));

        return $this->render('home/index.html.twig', [
            'goals' => $goals,
            'nextGoal' => $open[0] ?? null,
            'goalsDone' => count($goals) - count($open),
            'playerLabel' => ObjectLabel::player($player),
            'canReset' => $demoSession->isDemoEnvironment(),
            'status' => $statusService->getStatus($player->getId()),
            'options' => $buildOptions->forPlayer($player),
            'governors' => $governors->governors($player),
            'idleGovernors' => $governors->idleGovernors($player),
            'csrfToken' => $csrfTokens->get(),
            'storageKinds' => StorageKind::cases(),
            'timeSteps' => TimeStep::cases(),
        ]);
    }
}
