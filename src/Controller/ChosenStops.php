<?php

declare(strict_types=1);

namespace App\Controller;

use App\Planet\ValueObject\PlanetId;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * T-332: Die gewählte Route aus dem Formularfeld `stops`: Planeten-IDs mit Komma, leer für den direkten Flug.
 */
final class ChosenStops
{
    /** @return list<PlanetId>|null NULL: nichts zu wählen gewesen */
    public static function fromRequest(Request $request): ?array
    {
        if (!$request->request->has('stops')) {
            return null;
        }
        $value = $request->request->getString('stops');

        return $value === '' ? [] : array_map(
            static fn (string $id): PlanetId => Uuid::isValid($id) ? new PlanetId($id) : throw new BadRequestHttpException('Ungültige Route.'),
            explode(',', $value),
        );
    }
}
