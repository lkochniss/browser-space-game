<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\DemolishBuildingCommand;
use App\Building\Model\Building;
use App\Building\ValueObject\BuildingType;
use App\Common\Interface\CommandBusInterface;
use App\Common\Service\AdjustableClock;
use App\Demo\Service\DemoSession;
use App\Planet\Model\Planet;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/** T-313: Laufende und fällige Aufträge auf dem Heimatplaneten der Demo, für Web und Konsole. */
trait CompletionFixture
{
    /** Spielstart mit genug Baumaterial zu einer festen Uhrzeit. */
    private function startGame(): void
    {
        $this->clock()->reset(new DateTimeImmutable('2030-01-01 12:00:00 UTC'));
        self::getContainer()->get(DemoSession::class)->getOrCreatePlayer();
        $planet = $this->home();
        $planet->getResource(ResourceType::IRON_ORE)->setAmount(600);
        $planet->ensureResource(ResourceType::COAL)->setAmount(300);
        $this->entities()->flush();
    }

    /** Baut das Gebäude fertig und startet den Abriss, der noch läuft. */
    private function startDemolitionOfNew(BuildingType $type, ?StorageKind $kind = null): Building
    {
        $bus = self::getContainer()->get(CommandBusInterface::class);
        $planetId = $this->home()->getId();
        $building = $bus->dispatch(new BuildBuildingCommand($planetId, $type, $kind));
        $this->advanceTo($building->getFinishedAt()->modify('+1 second'));
        $bus->dispatch(new DemolishBuildingCommand($planetId, $building->getId()));

        return $building;
    }

    /** Neubau, der erst in `$seconds` fertig wird. Die gespeicherte Einwohnergrenze zählt ihn noch nicht. */
    private function addUnfinished(BuildingType $type, int $seconds): Building
    {
        $building = Building::createNewBuilding($type);
        $building->setFinishedAt($this->clock()->now()->modify(sprintf('+%d seconds', $seconds)));
        $this->home()->addBuilding($building, $this->clock()->now());
        $this->entities()->persist($building);
        $this->entities()->flush();

        return $building;
    }

    private function advanceTo(DateTimeImmutable $at): void
    {
        $this->clock()->advanceSeconds($at->getTimestamp() - $this->clock()->now()->getTimestamp());
    }

    private function home(): Planet
    {
        $player = self::getContainer()->get(\App\Player\Repository\PlayerRepository::class)->findAll()[0];

        return $player->getPlanets()->first();
    }

    /**
     * Gespeicherter Stand aller Tabellen, an Doctrine vorbei.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function dump(): array
    {
        $connection = $this->entities()->getConnection();
        $dump = [];
        foreach ($connection->createSchemaManager()->listTableNames() as $table) {
            $rows = $connection->fetchAllAssociative('SELECT * FROM ' . $table);
            usort($rows, static fn (array $a, array $b): int => serialize($a) <=> serialize($b));
            $dump[$table] = $rows;
        }
        ksort($dump);

        return $dump;
    }

    /** @return array<string, int> Rohstoff => gespeicherter Bestand des Heimatplaneten */
    private function storedAmounts(): array
    {
        $this->entities()->clear();
        $amounts = [];
        foreach ($this->home()->getResources() as $resource) {
            $amounts[$resource->getType()->value] = $resource->getAmount();
        }
        ksort($amounts);

        return $amounts;
    }

    private function clock(): AdjustableClock
    {
        return self::getContainer()->get(AdjustableClock::class);
    }

    private function entities(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
