<?php

declare(strict_types=1);

namespace App\GameState\Service;

use App\GameState\ValueObject\ObjectLabel;
use App\GameState\ValueObject\SalvageField;
use App\GameState\ValueObject\SalvageStatus;
use App\POI\Model\Poi;
use App\POI\Model\SalvageableField;
use App\POI\Repository\PoiRepository;
use App\POI\ValueObject\PoiId;
use App\Resource\ValueObject\ResourceType;
use App\Ship\Model\Ship;
use App\Ship\Service\SalvagePreviewService;
use App\Ship\ValueObject\SalvagePreview;
use App\SolarSystem\Model\SolarSystem;
use DateTimeImmutable;

/**
 * T-204: Bergbare Felder und der Stand der Bergung für die Anzeige. Nur lesend. Ob ein System erkundet ist,
 * prüft der Aufrufer.
 */
readonly class SalvageOverviewService
{
    public function __construct(private PoiRepository $pois, private SalvagePreviewService $previews)
    {
    }

    /** @return list<SalvageField> */
    public function fieldsOf(SolarSystem $system): array
    {
        $fields = [];
        foreach ($this->pois->findBySolarSystem($system) as $poi) {
            if (!$poi instanceof Poi || !$poi instanceof SalvageableField) {
                continue;
            }
            $contents = [];
            foreach ($poi->getContents() as $value => $amount) {
                if ($amount > 0) {
                    $contents[$value] = ['label' => ResourceType::from($value)->getLabel(), 'amount' => $amount];
                }
            }
            if ($contents !== []) {
                $fields[] = new SalvageField((string) $poi->getId(), ObjectLabel::poi($poi), $contents);
            }
        }
        usort($fields, static fn (SalvageField $a, SalvageField $b): int => $a->label <=> $b->label);

        return $fields;
    }

    /** Für ein fertiges Bergungsschiff an einem Planeten. */
    public function statusOf(Ship $ship, DateTimeImmutable $now): SalvageStatus
    {
        if ($ship->isSalvaging()) {
            $field = $this->pois->find(new PoiId((string) $ship->getSalvageTargetPoiId()));

            return new SalvageStatus($field === null ? 'Unbekanntes Feld' : ObjectLabel::poi($field), limit: $this->limitOf($ship, $now));
        }

        $system = $ship->getPlanet()?->getSolarSystem();
        $fields = $system === null ? [] : $this->fieldsOf($system);
        if ($fields === []) {
            return new SalvageStatus(null, blocker: 'In diesem System gibt es nichts zu bergen (Asteroiden- oder Trümmerfeld).');
        }
        foreach ($fields as $field) {
            foreach (array_keys($field->contents) as $value) {
                if ($ship->maxAddableResource(ResourceType::from($value), 1) > 0) {
                    return new SalvageStatus(null, $fields, previews: $this->previewsOf($ship, $fields, $now));
                }
            }
        }

        return new SalvageStatus(null, blocker: 'Der Laderaum ist voll.');
    }

    /** T-405: Grenze der laufenden Bergung als Satz, NULL: keine. */
    public function limitOf(Ship $ship, DateTimeImmutable $now): ?string
    {
        if ($ship->getSalvageAmountLeft() !== null) {
            return sprintf('Hört nach noch %d Einheiten auf.', $ship->getSalvageAmountLeft());
        }
        $until = $ship->getSalvageUntil();
        if ($until === null) {
            return null;
        }
        $minutes = intdiv(max(0, $until->getTimestamp() - $now->getTimestamp()) + 59, 60);

        return sprintf('Hört in %d h %02d min Spielzeit auf.', intdiv($minutes, 60), $minutes % 60);
    }

    /**
     * @param list<SalvageField> $fields
     *
     * @return array<string, SalvagePreview>
     */
    private function previewsOf(Ship $ship, array $fields, DateTimeImmutable $now): array
    {
        $previews = [];
        foreach ($fields as $choice) {
            $field = $this->pois->find(new PoiId($choice->id));
            if (!$field instanceof SalvageableField) {
                continue;
            }
            foreach (array_keys($choice->contents) as $value) {
                $preview = $this->previews->preview($ship, $field, ResourceType::from($value), null, $now);
                if ($preview !== null) {
                    $previews[$choice->id . ':' . $value] = $preview;
                }
            }
        }

        return $previews;
    }
}
