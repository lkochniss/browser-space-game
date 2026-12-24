<?php

declare(strict_types=1);

namespace App\Tests\Common;

use App\Common\Interface\AdvanceableClockInterface;
use App\Common\Interface\ClockInterface;
use App\Common\Service\StoredClock;
use App\Kernel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Filesystem\Filesystem;

/**
 * T-199: In dev, demo und prod müssen beide Uhr-Interfaces dasselbe StoredClock-Objekt liefern.
 * Es wird nur der Container gebaut, keine Datenbank geöffnet.
 */
final class ClockWiringTest extends TestCase
{
    #[DataProvider('environments')]
    public function test_both_clock_interfaces_are_the_same_stored_clock(string $env): void
    {
        $dir = sys_get_temp_dir() . '/clock_wiring_' . bin2hex(random_bytes(6));
        $kernel = new class($env, false, $dir) extends Kernel {
            public function __construct(string $env, bool $debug, private readonly string $dir)
            {
                parent::__construct($env, $debug);
            }

            public function getCacheDir(): string
            {
                return $this->dir . '/cache';
            }

            public function getBuildDir(): string
            {
                return $this->dir . '/cache';
            }

            public function getLogDir(): string
            {
                return $this->dir . '/log';
            }

            protected function build(ContainerBuilder $container): void
            {
                // Aliase sind privat: nur für diesen Test öffentlich machen.
                $container->addCompilerPass(new class implements CompilerPassInterface {
                    public function process(ContainerBuilder $container): void
                    {
                        $container->getAlias(ClockInterface::class)->setPublic(true);
                        $container->getAlias(AdvanceableClockInterface::class)->setPublic(true);
                    }
                });
            }
        };

        try {
            $kernel->boot();
            $clock = $kernel->getContainer()->get(ClockInterface::class);

            self::assertInstanceOf(StoredClock::class, $clock);
            self::assertSame($clock, $kernel->getContainer()->get(AdvanceableClockInterface::class));
        } finally {
            $kernel->shutdown();
            (new Filesystem())->remove($dir);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function environments(): iterable
    {
        yield 'dev' => ['dev'];
        yield 'demo' => ['demo'];
        yield 'prod' => ['prod'];
    }
}
