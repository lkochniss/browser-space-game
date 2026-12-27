<?php

declare(strict_types=1);

namespace App\Tests\Playthrough;

use App\Kernel;

/**
 * Without debug Symfony never notices changed services. So the cache is not shared with the test suite: it lies in
 * the container's own /tmp and is new in every run.
 */
final class PlaythroughKernel extends Kernel
{
    public function getCacheDir(): string
    {
        return sys_get_temp_dir() . '/playthrough-cache';
    }

    public function getBuildDir(): string
    {
        return $this->getCacheDir();
    }
}
