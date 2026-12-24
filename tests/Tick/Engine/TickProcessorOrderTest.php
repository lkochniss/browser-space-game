<?php

declare(strict_types=1);

namespace App\Tests\Tick\Engine;

use App\Tick\Engine\TickEngine;
use App\Tick\Processor\ConstructionCompletionProcessor;
use App\Tick\Processor\PopulationConsumptionProcessor;
use App\Tick\Processor\RecyclingProcessor;
use App\Tick\Processor\RefinementProductionProcessor;
use App\Tick\Processor\RenewableProductionProcessor;
use App\Tick\Processor\ResettlementProcessor;
use App\Tick\Processor\ResourceProductionProcessor;
use App\Tick\Processor\ShipSupplyProcessor;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * T-223: Die Reihenfolge der Tick-Processors wird aus dem echten Container gelesen.
 */
final class TickProcessorOrderTest extends KernelTestCase
{
    public function test_container_wires_processors_in_game_order(): void
    {
        self::bootKernel();
        $engine = self::getContainer()->get(TickEngine::class);

        $processors = (new \ReflectionProperty(TickEngine::class, 'processors'))->getValue($engine);
        $classes = [];
        foreach ($processors as $processor) {
            $classes[] = $processor::class;
        }

        self::assertSame([
            ConstructionCompletionProcessor::class,
            RenewableProductionProcessor::class,
            ResourceProductionProcessor::class,
            RefinementProductionProcessor::class,
            PopulationConsumptionProcessor::class,
            ShipSupplyProcessor::class,
            ResettlementProcessor::class,
            RecyclingProcessor::class,
        ], $classes);
    }
}
