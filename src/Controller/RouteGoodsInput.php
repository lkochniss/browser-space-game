<?php

declare(strict_types=1);

namespace App\Controller;

use App\Resource\ValueObject\ResourceType;
use App\Trade\Exception\InvalidTradeRouteException;
use App\Trade\ValueObject\RouteGood;
use App\Trade\ValueObject\TradeRouteRefusal;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/** T-341: Die Zeilen einer Richtung aus dem Formular der Seite Handel. Texte bleiben erhalten, damit eine Ablehnung sie wieder zeigt. */
final readonly class RouteGoodsInput
{
    /** @param list<array{resource: string, target: string, reserve: string}> $rows */
    private function __construct(public array $rows)
    {
    }

    public static function fromRequest(Request $request, string $direction): self
    {
        $rows = [];
        foreach ($request->request->all($direction) as $row) {
            $read = static fn (string $field): string => is_array($row) && is_string($row[$field] ?? null) ? trim($row[$field]) : '';
            $rows[] = ['resource' => $read('resource'), 'target' => $read('target'), 'reserve' => $read('reserve')];
        }

        return new self($rows);
    }

    /**
     * Leere Zeilen zählen nicht. Was keine ganze Zahl ist, wird zu einem ungültigen Wert, den die Prüfung der Route ablehnt.
     *
     * @return list<RouteGood>
     *
     * @throws InvalidTradeRouteException
     */
    public function goods(): array
    {
        $goods = [];
        foreach ($this->rows as $row) {
            if ($row['resource'] === '') {
                if ($row['target'] !== '' || $row['reserve'] !== '') {
                    throw new InvalidTradeRouteException(TradeRouteRefusal::GOOD_MISSING);
                }
                continue;
            }
            $goods[] = new RouteGood(
                ResourceType::tryFrom($row['resource']) ?? throw new BadRequestHttpException('Unbekannter Rohstoff.'),
                self::number($row['target']) ?? 0,
                $row['reserve'] === '' ? null : self::number($row['reserve']) ?? -1,
            );
        }

        return $goods;
    }

    private static function number(string $text): ?int
    {
        return filter_var($text, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE);
    }
}
