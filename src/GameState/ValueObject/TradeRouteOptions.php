<?php

declare(strict_types=1);

namespace App\GameState\ValueObject;

/** T-341: Was das Formular für eine neue Route ab dieser Quelle anbietet. */
final readonly class TradeRouteOptions
{
    /**
     * @param array<string, string>                                        $sources  Planet-ID => Name, alle eigenen
     * @param array<string, string>                                        $targets  dasselbe ohne die Quelle
     * @param array<string, string>                                        $ships    Schiff-ID => Name mit Laderaum, freie Transporter an der Quelle
     * @param list<array{value: string, label: string, stock: int}>        $goods    alle Waren mit dem Bestand der Quelle
     * @param array<string, int>                                           $reserves Name => vorgegebener Mindestbestand an der Quelle, nur über 0
     */
    public function __construct(
        public string $sourceId,
        public array $sources,
        public array $targets,
        public array $ships,
        public array $goods,
        public array $reserves,
        public int $maxGoods,
    ) {
    }
}
