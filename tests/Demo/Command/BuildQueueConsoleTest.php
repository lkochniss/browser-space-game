<?php

declare(strict_types=1);

namespace App\Tests\Demo\Command;

use App\Building\Command\BuildBuildingCommand;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Planet\Repository\PlanetRepository;
use App\Tick\Service\TimeAdvanceService;

/** T-365: Die Konsole zeigt die Bauschlange in Reihenfolge und sagt, warum sie steht. */
final class BuildQueueConsoleTest extends ConsoleTestCase
{
    public function test_status_lists_waiting_orders_in_order_with_the_reason_of_the_first(): void
    {
        $time = self::getContainer()->get(TimeAdvanceService::class);
        $time->advance($this->player->getId(), 1);
        $bus = self::getContainer()->get(CommandBusInterface::class);
        foreach ([BuildingType::HUB, BuildingType::IRON_MINE, BuildingType::WATER_RECLAIMER] as $type) {
            $bus->dispatch(new BuildBuildingCommand($this->home->getId(), $type));
        }
        $home = self::getContainer()->get(PlanetRepository::class)->find($this->home->getId());
        $home->getPopulation()->assign($home->getPopulation()->getFree());
        $this->em->flush();
        $time->advance($this->player->getId(), 60);

        $output = preg_replace('/\s+/', ' ', $this->play(['Status', 'Beenden']));

        self::assertMatchesRegularExpression(
            sprintf(
                '/1\. wartet: Neubau %s Stufe 1 Zu wenig freie Bevölkerung: [^.]+\. +2\. wartet: Neubau %s Stufe 1/u',
                preg_quote(BuildingType::IRON_MINE->getLabel(), '/'),
                preg_quote(BuildingType::WATER_RECLAIMER->getLabel(), '/'),
            ),
            $output,
        );
    }
}
