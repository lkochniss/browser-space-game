<?php

declare(strict_types=1);

namespace App\Controller;

use App\Demo\Service\DemoSession;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * T-034: Startseite der Web-Demo. Nutzt denselben Spielstand wie die Konsole.
 */
final class HomeController extends AbstractController
{
    #[Route('/', name: 'home', methods: ['GET'])]
    public function index(DemoSession $demoSession): Response
    {
        return $this->render('home/index.html.twig', [
            'playerId' => (string) $demoSession->getOrCreatePlayer()->getId(),
        ]);
    }
}
