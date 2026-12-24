<?php

declare(strict_types=1);

namespace App\Tests\Resource\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * T-213: Bestände ändert nur `StockLedger`. Wer sie an anderer Stelle ändern will,
 * ergänzt dort eine Methode.
 */
final class StockChangesOnlyInLedgerTest extends TestCase
{
    private const LEDGER = 'src/Resource/Service/StockLedger.php';

    /** Methoden, die einen Bestand ändern oder mit Inhalt anlegen. */
    private const STOCK_METHODS = [
        'setAmount', 'generateWithAmount', 'extract',
        'assign', 'release', 'grow', 'kill',
        'loadResource', 'unloadResource', 'loadPop', 'unloadPop',
        'loadResourceCargo', 'unloadResourceCargo', 'loadPopCargo', 'unloadPopCargo',
        'setPopulationOnStation',
    ];

    /** Models, die ihre eigenen Methoden intern aufrufen. */
    private const MODELS = [
        'src/Resource/Model/Resource.php',
        'src/Resource/Model/ResourceDeposit.php',
        'src/Ship/Model/Ship.php',
        'src/POI/Model/AsteroidField.php',
        'src/POI/Model/DebrisField.php',
    ];

    public function test_no_class_changes_stocks_directly(): void
    {
        $root = dirname(__DIR__, 3);
        $violations = [];
        $files = 0;
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/src')) as $file) {
            /** @var SplFileInfo $file */
            if ($file->getExtension() !== 'php') {
                continue;
            }
            ++$files;
            $path = substr($file->getPathname(), strlen($root) + 1);
            if ($path === self::LEDGER || in_array($path, self::MODELS, true)) {
                continue;
            }
            foreach (self::findViolations((string) file_get_contents($file->getPathname())) as $violation) {
                $violations[] = $path . ':' . $violation;
            }
        }

        self::assertGreaterThan(100, $files);
        self::assertSame([], $violations, 'Bestände nur über StockLedger ändern (T-213).');
    }

    public function test_only_the_demo_may_exceed_the_storage_limit(): void
    {
        $root = dirname(__DIR__, 3);
        $callers = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/src')) as $file) {
            if ($file->getExtension() === 'php'
                && preg_match('/->\s*seedAboveStorageLimit\s*\(/', (string) file_get_contents($file->getPathname())) === 1
            ) {
                $callers[] = substr($file->getPathname(), strlen($root) + 1);
            }
        }

        self::assertSame(['src/Demo/Service/DemoSession.php'], $callers);
    }

    #[DataProvider('directChanges')]
    public function test_the_check_recognizes_direct_changes(string $code): void
    {
        self::assertNotSame([], self::findViolations('<?php ' . $code));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function directChanges(): iterable
    {
        yield 'method' => ['$planet->getResource($type)->setAmount(1);'];
        yield 'line break' => ["\$planet->getPopulation()\n    ->grow (5);"];
        yield 'nullsafe' => ['$resource?->setAmount(1);'];
        yield 'static' => ['Resource::generateWithAmount($type, 5);'];
        yield 'first-class callable' => ['array_map($pop->kill(...), [1]);'];
        yield 'constructor' => ['new Resource($id, $type, 5);'];
        yield 'sql' => ['$connection->executeStatement("UPDATE resources SET amount = 5");'];
    }

    /**
     * @return list<string> "Zeile Aufruf"
     */
    private static function findViolations(string $code): array
    {
        $tokens = array_values(array_filter(
            \PhpToken::tokenize($code),
            static fn (\PhpToken $token): bool => !$token->isIgnorable(),
        ));

        $violations = [];
        foreach ($tokens as $i => $token) {
            $previous = $tokens[$i - 1] ?? null;
            $isCall = ($tokens[$i + 1] ?? null)?->text === '(';
            if ($isCall
                && $previous?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON]) === true
                && in_array($token->text, self::STOCK_METHODS, true)
            ) {
                $violations[] = $token->line . ' ' . $token->text;
            }
            if ($isCall && $previous?->is(T_NEW) === true
                && in_array($token->text, ['Resource', 'Population'], true)
            ) {
                $violations[] = $token->line . ' new ' . $token->text;
            }
            if ($token->is([T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE])
                && preg_match('/\b(update|insert\s+into)\s+(resources|resource_deposits|planets)\b/i', $token->text) === 1
            ) {
                $violations[] = $token->line . ' SQL';
            }
        }

        return $violations;
    }
}
