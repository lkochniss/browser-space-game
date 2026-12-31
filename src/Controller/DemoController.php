<?php

declare(strict_types=1);

namespace App\Controller;

use App\Common\Service\CsrfTokens;
use App\Demo\Service\DemoActionLogger;
use App\Demo\Service\DemoSession;
use App\GameState\ValueObject\ObjectLabel;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * T-207: Neues Spiel im Web. Die Route gibt es nur in der Demo-Umgebung (und in Tests).
 */
final class DemoController extends AbstractController
{
    private const CONFIRMATION = 'neu';

    #[Route('/demo/reset', name: 'demo_reset', methods: ['POST'], env: 'demo')]
    #[Route('/demo/reset', name: 'demo_reset', methods: ['POST'], env: 'test')]
    public function reset(Request $request, DemoSession $demoSession, DemoActionLogger $logger, CsrfTokens $csrfTokens): Response
    {
        if (!$csrfTokens->isValid($request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Ungültiges oder fehlendes CSRF-Token.');
        }

        if ($request->request->getString('confirm') !== self::CONFIRMATION) {
            $this->addFlash('error', sprintf('Nichts gelöscht. Für ein neues Spiel „%s“ eingeben.', self::CONFIRMATION));
        } else {
            // Wie in der Konsole: das bisherige Protokoll wird gesichert.
            $logger->backupOnReset();
            $this->addFlash('success', sprintf('Neues Spiel begonnen. Neuer %s.', ObjectLabel::player($demoSession->reset())));
        }

        return $this->redirectToRoute('home', status: Response::HTTP_SEE_OTHER);
    }
}
