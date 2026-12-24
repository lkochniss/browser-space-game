<?php

declare(strict_types=1);

namespace App\Controller;

use App\Demo\Service\DemoSession;
use App\GameState\Service\PlayerStatusService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * T-034: Startseite der Web-Demo. Nutzt denselben Spielstand wie die Konsole.
 */
final class HomeController extends AbstractController
{
    #[Route('/', name: 'home', methods: ['GET'])]
    public function index(DemoSession $demoSession, PlayerStatusService $statusService): Response
    {
        $status = $statusService->getStatus($demoSession->getOrCreatePlayer()->getId());

        return $this->render('home/index.html.twig', [
            'playerId' => $status->playerId,
            'planets' => $status->planets,
        ]);
    }
}
