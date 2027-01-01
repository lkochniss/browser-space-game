<?php

declare(strict_types=1);

namespace App\Demo\EventListener;

use App\Controller\FleetController;
use App\Demo\Service\DemoActionLogger;
use App\Demo\Service\DemoSession;
use App\Demo\Service\StateSnapshotter;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Throwable;

/**
 * T-207: Jede ändernde Web-Anfrage steht im selben Protokoll wie die Aktionen der Konsole, auch eine abgelehnte.
 * Abgelehnt ist sie bei einem HTTP-Fehler oder einer neuen Fehlermeldung. Läuft noch unter der Weltsperre.
 */
final readonly class LogWebAction
{
    /** Request-Attribut für Ablehnungen, die die Seite selbst zeigt statt als Flash-Meldung. */
    public const REFUSAL = 'demo_refusal';

    private const EARLIER_ERRORS = 'demo_log_earlier_errors';

    /** Route => Name der Aktion wie im Menü der Konsole, soweit es sie dort gibt. */
    private const ACTIONS = [
        'building_build' => 'Gebäude bauen',
        'building_upgrade' => 'Gebäude ausbauen',
        'building_cancel' => 'Bau abbrechen',
        'building_unqueue' => 'Bauauftrag entfernen',
        'building_demolish' => 'Gebäude abreißen',
        'building_repair' => 'Gebäude reparieren',
        'ship_repair' => 'Schiff reparieren',
        'storage_limit_set' => 'Lagergrenzen',
        'bulk_shares_set' => 'Schüttgut aufteilen',
        'stock_discard' => 'Bestand abwerfen',
        'time_advance' => 'Zeit vorspulen',
        'research_start' => 'Forschung',
        'research_queue' => 'Forschung vormerken',
        'research_unqueue' => 'Vormerkung entfernen',
        'ship_build' => 'Schiff bauen',
        'ship_jettison' => 'Fracht abwerfen',
        'ship_salvage_start' => 'Bergung starten',
        'ship_salvage_stop' => 'Bergung beenden',
        'ship_shuttle_start' => 'Pendelbergung starten',
        'ship_shuttle_stop' => 'Pendelbergung beenden',
        'fleet_create' => 'Flotte bilden',
        'fleet_move' => 'Flug starten',
        'fleet_abort' => 'Flug abbrechen',
        'fleet_disband' => 'Flotte auflösen',
        'colony_start' => 'Planet kolonisieren',
        'colony_abort' => 'Kolonieflug abbrechen',
        'probe_build' => 'Sonde bauen',
        'probe_launch' => 'Sonde losschicken',
        'nest_attack' => 'Piratennest angreifen',
        'trade_create' => 'Handelsroute anlegen',
        'trade_pause' => 'Handelsroute pausieren',
        'trade_resume' => 'Handelsroute fortsetzen',
        'trade_cancel' => 'Handelsroute beenden',
        'captain_train' => 'Captain ausbilden',
        'governor_train' => 'Gouverneur ausbilden',
        'governor_assign' => 'Gouverneur einsetzen',
        'governor_recall' => 'Gouverneur abziehen',
        'governor_task' => 'Lieferaufgabe setzen',
        'governor_task_delete' => 'Lieferaufgabe löschen',
        'stargate_start' => 'Sternentor',
        'stargate_pause' => 'Sternentor',
        'stargate_resume' => 'Sternentor',
        'demo_reset' => 'Demo zurücksetzen',
    ];

    public function __construct(
        private DemoSession $demoSession,
        private DemoActionLogger $log,
        private StateSnapshotter $snapshotter,
        private LoggerInterface $logger,
    ) {
    }

    #[AsEventListener]
    public function beforeAction(ControllerEvent $event): void
    {
        $request = $event->getRequest();
        if ($event->isMainRequest() && !$request->isMethodSafe() && $this->demoSession->isDemoEnvironment()) {
            $request->attributes->set(self::EARLIER_ERRORS, count($this->errors($request)));
        }
    }

    #[AsEventListener]
    public function afterAction(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $earlier = $request->attributes->get(self::EARLIER_ERRORS);
        if (!$event->isMainRequest() || !is_int($earlier)) {
            return;
        }

        $status = $event->getResponse()->getStatusCode();
        $errors = array_slice($this->errors($request), $earlier);
        $refusal = $request->attributes->get(self::REFUSAL);
        if (is_string($refusal)) {
            $errors[] = $refusal;
        }
        if ($errors === [] && $status >= 400) {
            $errors[] = 'HTTP ' . $status;
        }

        // Ein Fehler beim Protokollieren darf die Aktion nicht scheitern lassen.
        try {
            $player = $this->demoSession->peekPlayer();
            $this->log->log(
                $this->actionName($request),
                $this->params($request),
                $player === null ? [] : $this->snapshotter->snapshot($player),
                $errors === [],
                $errors === [] ? null : implode(' ', $errors),
            );
        } catch (Throwable $e) {
            $this->logger->warning('Demo-Protokoll konnte nicht geschrieben werden.', ['exception' => $e]);
        }
    }

    private function actionName(Request $request): string
    {
        $route = $request->attributes->getString('_route');
        if ($route === 'ship_cargo') {
            $unload = ($request->request->all()['action'] ?? null) === 'unload';
            if (($request->request->all()['resource'] ?? null) === FleetController::PASSENGERS) {
                return $unload ? 'Passagiere ausladen' : 'Passagiere einladen';
            }

            return $unload ? 'Fracht entladen' : 'Fracht laden';
        }

        return self::ACTIONS[$route] ?? $route;
    }

    /** @return array<string, mixed> */
    private function params(Request $request): array
    {
        $params = [...$request->attributes->get('_route_params', []), ...$request->request->all()];
        unset($params['_token']);

        return $params;
    }

    /** @return list<string> */
    private function errors(Request $request): array
    {
        $session = $request->hasSession() ? $request->getSession() : null;

        return $session instanceof FlashBagAwareSessionInterface ? array_values($session->getFlashBag()->peek('error')) : [];
    }
}
