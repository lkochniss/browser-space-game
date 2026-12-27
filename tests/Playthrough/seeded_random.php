<?php

declare(strict_types=1);

/**
 * Makes a whole game follow mt_srand(): these functions shadow the real random numbers in the namespaces that use
 * them, for galaxies, the seed of the world ticks and all IDs. IDs matter because they decide ties and the order of
 * query results. Loaded by playthroughs only.
 */

namespace App\Tests\Playthrough {
    function seededBytes(int $length): string
    {
        $bytes = '';
        for ($i = 0; $i < $length; ++$i) {
            $bytes .= chr(mt_rand(0, 255));
        }

        return $bytes;
    }
}

namespace App\Planet\Service {
    function random_int(int $min, int $max): int
    {
        return mt_rand($min, $max);
    }
}

namespace App\SolarSystem\Service {
    function random_int(int $min, int $max): int
    {
        return mt_rand($min, $max);
    }
}

namespace App\Common\Service {
    function random_int(int $min, int $max): int
    {
        return mt_rand($min, $max);
    }
}

namespace App\Tick\Service {
    function random_bytes(int $length): string
    {
        return \App\Tests\Playthrough\seededBytes($length);
    }
}

namespace Ramsey\Uuid\Generator {
    function random_bytes(int $length): string
    {
        return \App\Tests\Playthrough\seededBytes($length);
    }
}
