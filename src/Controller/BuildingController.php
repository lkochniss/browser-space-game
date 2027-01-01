<?php

declare(strict_types=1);

namespace App\Controller;

use App\Building\Command\BuildBuildingCommand;
use App\Building\Command\CancelBuildCommand;
use App\Building\Command\DemolishBuildingCommand;
use App\Building\Command\RemoveBuildOrderCommand;
use App\Building\Command\RepairBuildingCommand;
use App\Building\Command\UpgradeBuildingCommand;
use App\Building\Exception\InsufficientResourcesException;
use App\Building\Model\BuildOrder;
use App\Building\Service\BuildingCostConfig;
use App\Building\Service\RepairBuildingCommandService;
use App\Building\ValueObject\BuildingCost;
use App\Building\ValueObject\BuildingId;
use App\Building\ValueObject\BuildingType;
use App\Building\ValueObject\BuildJob;
use App\Common\Interface\ClockInterface;
use App\Common\Interface\CommandBusInterface;
use App\Common\Interface\CommandInterface;
use App\Common\Service\CsrfTokens;
use App\Common\Service\DiscardChanges;
use App\Demo\Service\DemoSession;
use App\GameState\Service\BuildOptionService;
use App\GameState\Service\RefusalText;
use App\Planet\Command\DiscardStockCommand;
use App\Planet\Command\SetBulkSharesCommand;
use App\Planet\Command\SetStorageLimitCommand;
use App\Planet\Model\Planet;
use App\Planet\Service\DiscardStockCommandService;
use App\Resource\Service\StockLedger;
use App\Resource\ValueObject\ResourceType;
use App\Resource\ValueObject\StorageKind;
use DomainException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Throwable;

/**
 * T-200: Bauen, Ausbauen und Abbrechen im Web (ab T-336 auch Abreißen und Lagergrenzen), mit denselben Commands wie die Konsole.
 * Jede Aktion prüft CSRF-Token und Besitz des Planeten und leitet auf die Statusseite zurück. T-357: dazu Schüttgut aufteilen und
 * Bestand abwerfen.
 */
#[Route('/planets/{planetId}', requirements: ['planetId' => Requirement::UUID])]
final class BuildingController extends AbstractController
{
    public function __construct(
        private readonly DemoSession $demoSession,
        private readonly CommandBusInterface $bus,
        private readonly CsrfTokens $csrfTokens,
        private readonly DiscardChanges $discardChanges,
        private readonly RefusalText $refusals,
        private readonly StockLedger $stock,
        private readonly BuildingCostConfig $costConfig,
        private readonly RepairBuildingCommandService $repairService,
        private readonly BuildOptionService $buildOptions,
        private readonly ClockInterface $clock,
        private readonly DiscardStockCommandService $discardStock,
    ) {
    }

    #[Route('/buildings', name: 'building_build', methods: ['POST'])]
    public function build(Request $request, string $planetId): Response
    {
        $planet = $this->ownPlanet($request, $planetId);
        $type = BuildingType::tryFrom($request->request->getString('type'))
            ?? throw new BadRequestHttpException('Unbekannter Gebäudetyp.');

        return $this->run(
            $planet,
            new BuildBuildingCommand($planet->getId(), $type, $this->storageKind($request)),
            sprintf('Bau gestartet: %s.', $type->getLabel()),
            $this->costConfig->getCost($type),
        );
    }

    #[Route('/buildings/{buildingId}/upgrade', name: 'building_upgrade', requirements: ['buildingId' => Requirement::UUID], methods: ['POST'])]
    public function upgrade(Request $request, string $planetId, string $buildingId): Response
    {
        $planet = $this->ownPlanet($request, $planetId);
        $cost = null;
        $name = 'Gebäude';
        foreach ($planet->getBuildings() as $building) {
            if ((string) $building->getId() === $buildingId) {
                $level = $building->getLevel() + $planet->countWaiting(BuildJob::UPGRADE, $building);
                $cost = $this->costConfig->getCost($building->getType(), $level);
                $name = $building->getType()->getLabel();
            }
        }

        return $this->run(
            $planet,
            new UpgradeBuildingCommand($planet->getId(), new BuildingId($buildingId), $this->storageKind($request)),
            sprintf('Ausbau gestartet: %s.', $name),
            $cost,
        );
    }

    #[Route('/buildings/{buildingId}/cancel', name: 'building_cancel', requirements: ['buildingId' => Requirement::UUID], methods: ['POST'])]
    public function cancel(Request $request, string $planetId, string $buildingId): Response
    {
        $planet = $this->ownPlanet($request, $planetId);

        return $this->run(
            $planet,
            new CancelBuildCommand($planet->getId(), new BuildingId($buildingId)),
            'Auftrag abgebrochen: 50 % der Rohstoffe und die Bevölkerung sind zurück. Wartende Ausbauten des Gebäudes sind entfernt und voll erstattet.',
        );
    }

    #[Route('/build-queue/{orderId}/remove', name: 'building_unqueue', requirements: ['orderId' => Requirement::UUID], methods: ['POST'])]
    public function unqueue(Request $request, string $planetId, string $orderId): Response
    {
        $planet = $this->ownPlanet($request, $planetId);

        return $this->run(
            $planet,
            new RemoveBuildOrderCommand($planet->getId(), new BuildingId($orderId)),
            'Auftrag entfernt: Alle Rohstoffe sind zurück. Spätere Ausbauten desselben Gebäudes sind mit entfernt.',
        );
    }

    #[Route('/buildings/{buildingId}/demolish', name: 'building_demolish', requirements: ['buildingId' => Requirement::UUID], methods: ['POST'])]
    public function demolish(Request $request, string $planetId, string $buildingId): Response
    {
        $planet = $this->ownPlanet($request, $planetId);

        return $this->run(
            $planet,
            new DemolishBuildingCommand($planet->getId(), new BuildingId($buildingId)),
            'Abriss gestartet. Die Rückgabe folgt, wenn er fertig ist.',
        );
    }

    #[Route('/buildings/{buildingId}/repair', name: 'building_repair', requirements: ['buildingId' => Requirement::UUID], methods: ['POST'])]
    public function repair(Request $request, string $planetId, string $buildingId): Response
    {
        $planet = $this->ownPlanet($request, $planetId);
        $cost = null;
        $name = 'Gebäude';
        foreach ($planet->getBuildings() as $building) {
            if ((string) $building->getId() === $buildingId) {
                $cost = $this->repairService->getCost($building);
                $name = $building->getType()->getLabel();
            }
        }

        return $this->run(
            $planet,
            new RepairBuildingCommand($planet->getId(), new BuildingId($buildingId)),
            sprintf('Repariert: %s, Zustand wieder 100 %%.', $name),
            $cost,
        );
    }

    #[Route('/storage-limits', name: 'storage_limit_set', methods: ['POST'])]
    public function setStorageLimit(Request $request, string $planetId): Response
    {
        $planet = $this->ownPlanet($request, $planetId);
        $resource = ResourceType::tryFrom($request->request->getString('resource'))
            ?? throw new BadRequestHttpException('Unbekannter Rohstoff.');
        $value = $request->request->getString('percent');
        // Alles außer einer Zahl lehnt die Spielaktion als außerhalb von 0 bis 100 ab.
        $percent = preg_match('/^\d{1,3}$/', $value) === 1 ? (int) $value : -1;

        return $this->run(
            $planet,
            new SetStorageLimitCommand($planet->getPlayer()->getId(), $planet->getId(), $resource, $percent),
            sprintf('Lagergrenze gesetzt: %s %d %%.', $resource->getLabel(), $percent),
        );
    }

    #[Route('/bulk-shares', name: 'bulk_shares_set', methods: ['POST'])]
    public function setBulkShares(Request $request, string $planetId): Response
    {
        $planet = $this->ownPlanet($request, $planetId);
        $percents = [];
        foreach ($request->request->all('shares') as $resource => $value) {
            // Alles außer einer Zahl lehnt die Spielaktion als außerhalb von 0 bis 100 ab.
            $percents[$resource] = is_string($value) && preg_match('/^\d{1,3}$/', $value) === 1 ? (int) $value : -1;
        }

        return $this->run(
            $planet,
            new SetBulkSharesCommand($planet->getPlayer()->getId(), $planet->getId(), $percents),
            sprintf('%s neu verteilt.', StorageKind::BULK->getLabel()),
        );
    }

    /** T-357: Die Rückfrage vor dem Abwerfen. Liest nur, darum GET ohne Token. */
    #[Route('/discard', name: 'stock_discard_confirm', methods: ['GET'])]
    public function confirmDiscard(Request $request, string $planetId): Response
    {
        $planet = $this->findOwnPlanet($planetId);
        [$resource, $amount] = self::discardInput($request->query);
        try {
            $this->discardStock->check($planet->getPlayer()->getId(), $planet->getId(), $resource, $amount);
        } catch (DomainException $e) {
            $this->addFlash('error', $this->refusals->for($e));

            return $this->redirectToRoute('home', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('home/discard.html.twig', [
            'planetId' => $planetId,
            'planet' => sprintf('%s (%s)', $planet->getSolarSystem()?->getName() ?? 'Unbekanntes System', $planet->getType()->getLabel()),
            'resource' => $resource,
            'amount' => $amount,
            'csrfToken' => $this->csrfTokens->get(),
        ]);
    }

    #[Route('/discard', name: 'stock_discard', methods: ['POST'])]
    public function discardStock(Request $request, string $planetId): Response
    {
        $planet = $this->ownPlanet($request, $planetId);
        [$resource, $amount] = self::discardInput($request->request);

        return $this->run(
            $planet,
            new DiscardStockCommand($planet->getPlayer()->getId(), $planet->getId(), $resource, $amount),
            sprintf('%d %s abgeworfen.', $amount, $resource->getLabel()),
        );
    }

    /**
     * Eine Menge, die keine ganze Zahl ist, wird zu 0 und damit von der Spielaktion abgelehnt.
     *
     * @return array{ResourceType, int}
     */
    private static function discardInput(InputBag $input): array
    {
        $resource = ResourceType::tryFrom($input->getString('resource'))
            ?? throw new BadRequestHttpException('Unbekannter Rohstoff.');

        return [$resource, (int) filter_var($input->getString('amount'), FILTER_VALIDATE_INT)];
    }

    private function run(Planet $planet, CommandInterface $command, string $success, ?BuildingCost $cost = null): Response
    {
        try {
            $result = $this->bus->dispatch($command);
            $this->addFlash('success', $result instanceof BuildOrder
                ? sprintf('In die Bauschlange eingereiht: %s %s.', $result->getJob()->getLabel(), $result->getType()->getLabel())
                : $success);
            $this->flashOverflow();
        } catch (DomainException $e) {
            // Vor dem Verwerfen: die Hinweise brauchen den noch geladenen Planeten.
            $hints = $e instanceof InsufficientResourcesException && $cost !== null
                ? $this->buildOptions->storageHints($planet, $cost, $this->clock->now())
                : [];
            $this->discard();
            $this->addFlash('error', implode(' ', [$this->refusals->for($e), ...$hints]));
            $this->flashOverflow();
        } catch (Throwable $e) {
            $this->discard();

            throw $e;
        }

        return $this->redirectToRoute('home', status: Response::HTTP_SEE_OTHER);
    }

    private function flashOverflow(): void
    {
        foreach ($this->stock->pullOverflow() as $lost) {
            $this->addFlash('info', sprintf('Lager voll, Überschuss verfallen: %d %s.', $lost->amount, $lost->resource->getLabel()));
        }
    }

    private function discard(): void
    {
        // Die gescheiterte Aktion hat selbst nichts gebucht. Der Verlust durch vorher fertige Bauten
        // (T-313) ist gespeichert und bleibt gemerkt.
        $this->stock->discardOverflow();
        $this->discardChanges->__invoke();
    }

    private function ownPlanet(Request $request, string $planetId): Planet
    {
        if (!$this->csrfTokens->isValid($request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Ungültiges oder fehlendes CSRF-Token.');
        }

        return $this->findOwnPlanet($planetId);
    }

    private function findOwnPlanet(string $planetId): Planet
    {
        foreach ($this->demoSession->findPlayer()?->getPlanets() ?? [] as $planet) {
            if ((string) $planet->getId() === $planetId) {
                return $planet;
            }
        }

        throw $this->createNotFoundException('Planet nicht gefunden.');
    }

    private function storageKind(Request $request): ?StorageKind
    {
        $value = $request->request->getString('storage_kind');
        if ($value === '') {
            return null;
        }

        return StorageKind::tryFrom($value) ?? throw new BadRequestHttpException('Unbekannte Lagerart.');
    }
}
