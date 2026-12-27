<?php

declare(strict_types=1);

namespace App\Tick\EventListener;

use App\Tick\Service\WorldLock;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\FinishRequestEvent;

/**
 * T-044: Jede ändernde Web-Anfrage läuft unter der Weltsperre, vom Laden bis zur fertigen Antwort.
 * Lesende Seiten warten nicht.
 */
final readonly class LockWorldDuringAction
{
    public function __construct(private WorldLock $lock)
    {
    }

    #[AsEventListener]
    public function beforeAction(ControllerEvent $event): void
    {
        if ($event->isMainRequest() && !$event->getRequest()->isMethodSafe()) {
            $this->lock->acquire();
        }
    }

    /** Läuft auch nach einer Exception und bevor die Antwort gesendet wird. */
    #[AsEventListener]
    public function afterAction(FinishRequestEvent $event): void
    {
        if ($event->isMainRequest()) {
            $this->lock->unlock();
        }
    }
}
