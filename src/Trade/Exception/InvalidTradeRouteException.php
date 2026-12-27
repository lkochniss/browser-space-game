<?php

declare(strict_types=1);

namespace App\Trade\Exception;

use App\Resource\ValueObject\ResourceType;
use App\Trade\ValueObject\TradeRouteRefusal;

final class InvalidTradeRouteException extends \DomainException
{
    public function __construct(public readonly TradeRouteRefusal $refusal, public readonly ?ResourceType $resource = null)
    {
        parent::__construct(sprintf('Trade route refused: %s%s', $refusal->name, $resource === null ? '' : ' (' . $resource->value . ')'));
    }
}
