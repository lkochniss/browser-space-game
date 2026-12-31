<?php

declare(strict_types=1);

namespace App\Tick\Processor;

use App\Planet\Model\Planet;
use App\Stargate\Service\StargateDeliveryService;
use App\Tick\Interface\TickProcessorInterface;
use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/** T-279: Beliefert das Sternentor von der Heimat. Läuft zuletzt, damit die Güter dieses Ticks schon zählen. */
#[AsTaggedItem(priority: 5)]
readonly class StargateProcessor implements TickProcessorInterface
{
    public function __construct(private StargateDeliveryService $deliveries)
    {
    }

    public function process(Planet $planet, ?DateTimeImmutable $now = null): void
    {
        if ($planet->isHomePlanet()) {
            $this->deliveries->deliverFrom($planet, $now);
        }
    }
}
