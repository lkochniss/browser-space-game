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
        'setAmount', 'generateWithAmount', 'generateDepositWithAmount', 'extract',
        'assign', 'release', 'grow', 'kill',
        'loadResource', 'unloadResource', 'loadPop', 'unloadPop',
        'loadResourceCargo', 'unloadResourceCargo', 'loadPopCargo', 'unloadPopCargo',
        'setPopulationOnStation', 'setSupplies', 'overfillSupplies', 'setColonySupply',
    ];

    /** Klassen, die nur die Models und der Ledger mit Inhalt anlegen. */
    private const STOCK_CLASSES = ['resource', 'resourcedeposit', 'population'];

    /** Klassen und Tabellen, deren Zeilen einen Bestand enthalten. */
    private const STOCK_ENTITIES = [
        'resource', 'resourcedeposit', 'population', 'planet', 'ship',
        'poi', 'spacestation', 'asteroidfield', 'debrisfield',
    ];
    private const STOCK_TABLES = 'resources|resource_deposits|planets|ships|pois';

    /** SQL an Bestandstabellen, das keinen Bestand ändert. */
    private const ALLOWED = [
        // Rüstet Heimat, Herkunft (T-213) und Laderaum (T-329) in alten Spielständen nach, Bestände bleiben.
        'src/Demo/Service/DemoSession.php' => ['SQL ships', 'SQL ships', 'SQL ships'],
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
            $found = self::findViolations((string) file_get_contents($file->getPathname()));
            $kinds = array_map(static fn (string $violation): string => explode(' ', $violation, 2)[1], $found);
            if ($kinds !== [] && $kinds === (self::ALLOWED[$path] ?? null)) {
                continue;
            }
            foreach ($found as $violation) {
                $violations[] = $path . ':' . $violation;
            }
        }

        self::assertGreaterThan(100, $files);
        self::assertSame([], $violations, 'Bestände nur über StockLedger ändern (T-213).');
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
        yield 'other case' => ['$resource->SETAMOUNT(1);'];
        yield 'deposit factory' => ['ResourceDeposit::generateDepositWithAmount($type, 5);'];
        yield 'deposit constructor' => ['new ResourceDeposit($id, $type, 5);'];
        yield 'fully qualified' => ['new \App\Resource\Model\Resource($id, $type, 5);'];
        yield 'imported namespace' => ['use App\Resource\Model; new Model\ResourceDeposit($id, $type, 5);'];
        yield 'namespace relative' => ['namespace App\Resource\Model; new namespace\Resource($id, $type, 5);'];
        yield 'alias' => ['use App\Resource\Model\Resource as Stock; new Stock($id, $type, 5);'];
        yield 'alias in a list' => ['use App\Foo, App\Resource\Model\ResourceDeposit as Mine; new Mine($id, $type, 5);'];
        yield 'alias in a group' => ['use App\Resource\{Service\Foo, Model\Resource as Stock}; new Stock($id, $type, 5);'];
        yield 'sql' => ['$connection->executeStatement("UPDATE resources SET amount = 5");'];
        yield 'sql with variable' => ['$connection->executeStatement("UPDATE resources SET amount = $amount");'];
        yield 'sql heredoc' => ["\$sql = <<<'SQL'\n    update `planets`\n    SET population_total = 5\n    SQL;"];
        yield 'sql insert' => ['$sql = "INSERT OR REPLACE INTO resource_deposits VALUES (1)";'];
        yield 'sql delete' => ['$sql = "DELETE FROM ships";'];
        yield 'dbal update' => ['$connection->update("resources", ["amount" => 5], ["id" => 1]);'];
        yield 'dbal insert' => ['$connection->insert(\'resource_deposits\', $row);'];
        yield 'dbal delete, named argument' => ['$connection->delete(criteria: [], table: "resources");'];
        yield 'query builder' => ['$em->createQueryBuilder()->update(Resource::class, "r")->set("r.amount", 5);'];
        yield 'query builder with alias' => ['use App\Planet\Model\Planet as P; $qb->delete(P::class, "p");'];
        yield 'query builder with class string' => ['$qb->update("App\\\\Resource\\\\Model\\\\Resource", "r");'];
        yield 'repository query builder' => ['$this->createQueryBuilder("r")->update()->set("r.amount", 5);'];
        yield 'dql' => ['$em->createQuery("UPDATE App\Resource\Model\Resource r SET r.amount = 5");'];
        yield 'dql delete without from' => ['$em->createQuery("delete App\Ship\Model\Ship s");'];
        yield 'dql with class constant' => ['$em->createQuery("UPDATE " . Resource::class . " r SET r.amount = 5");'];
        yield 'dql with sprintf' => ['$em->createQuery(sprintf("UPDATE %s r SET r.amount = 5", Resource::class));'];
    }

    #[DataProvider('harmlessCode')]
    public function test_the_check_ignores_code_that_changes_no_stock(string $code): void
    {
        self::assertSame([], self::findViolations('<?php ' . $code));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function harmlessCode(): iterable
    {
        yield 'reading' => ['$planet->getResource($type)->getAmount();'];
        yield 'own method declaration' => ['class A { public function release(): void {} }'];
        yield 'select' => ['$sql = "SELECT amount FROM resources";'];
        yield 'other table' => ['$connection->insert("world_clock", ["resources" => 1]);'];
        yield 'other sql' => ['$connection->executeStatement("UPDATE world_clock SET id = 1");'];
        yield 'similar table name' => ['$connection->executeStatement("DELETE FROM planets_seen");'];
        yield 'other class with the alias of a stock class' => ['use App\Foo\Bar as ResourceView; new ResourceView(5);'];
        yield 'other query builder' => ['$qb->update(Player::class, "p");'];
        yield 'entity in a later argument' => ['$cache->delete($key, Resource::class);'];
    }

    /**
     * @return list<string> "Zeile Art"
     */
    private static function findViolations(string $code): array
    {
        $tokens = array_values(array_filter(
            \PhpToken::tokenize($code),
            static fn (\PhpToken $token): bool => !$token->isIgnorable(),
        ));
        $imports = self::imports($tokens);
        $methods = array_map(strtolower(...), self::STOCK_METHODS);
        $tables = self::STOCK_TABLES;

        $violations = [];
        foreach ($tokens as $i => $token) {
            $previous = $tokens[$i - 1] ?? null;
            $isCall = ($tokens[$i + 1] ?? null)?->text === '(';
            $name = strtolower($token->text);
            if ($isCall && $previous?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON]) === true) {
                if (in_array($name, $methods, true)) {
                    $violations[] = $token->line . ' ' . $token->text;
                }
                if (in_array($name, ['update', 'insert', 'delete'], true)
                    && self::targetsStock(self::firstArguments($tokens, $i + 1), $imports, $name)
                ) {
                    $violations[] = $token->line . ' ' . $token->text;
                }
            }
            if ($previous?->is(T_NEW) === true
                && in_array(self::shortName($token->text, $imports), self::STOCK_CLASSES, true)
            ) {
                $violations[] = $token->line . ' new ' . $token->text;
            }
            if (!$token->is([T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE])) {
                continue;
            }
            $write = '\b(?:update(?:\s+or\s+\w+)?|(?:insert|replace)(?:\s+or\s+\w+)?\s+into|delete(?:\s+from)?)\s+';
            if (preg_match('/' . $write . '["`\\\\]*(' . $tables . ')\b/i', $token->text, $match) === 1) {
                $violations[] = $token->line . ' SQL ' . strtolower($match[1]);
            } elseif (preg_match('/' . $write . '\\\\*App\\\\([\w\\\\]+)/i', $token->text, $match) === 1) {
                if (in_array(self::shortName($match[1], []), self::STOCK_ENTITIES, true)) {
                    $violations[] = $token->line . ' DQL';
                }
            } elseif (preg_match('/' . $write . '(?:["\']$|%(?:\d+\$)?s)/i', $token->text) === 1
                // "UPDATE " . X::class oder sprintf("UPDATE %s", X::class)
                && in_array(($tokens[$i + 1] ?? null)?->text, ['.', ','], true)
                && ($tokens[$i + 3] ?? null)?->is(T_DOUBLE_COLON) === true
                && in_array(self::shortName($tokens[$i + 2]->text, $imports), self::STOCK_ENTITIES, true)
            ) {
                $violations[] = $token->line . ' DQL';
            }
        }

        return $violations;
    }

    /**
     * Das erste Argument und, falls benannt, `table:` bzw. `delete:`/`update:`.
     *
     * @param list<\PhpToken> $tokens
     * @return list<list<\PhpToken>>
     */
    private static function firstArguments(array $tokens, int $open): array
    {
        $arguments = [[]];
        $depth = 0;
        for ($i = $open + 1; isset($tokens[$i]); ++$i) {
            $text = $tokens[$i]->text;
            if ($depth === 0 && $text === ')') {
                break;
            }
            $depth += in_array($text, ['(', '[', '{'], true) ? 1 : 0;
            $depth -= in_array($text, [')', ']', '}'], true) ? 1 : 0;
            if ($depth === 0 && $text === ',') {
                $arguments[] = [];
                continue;
            }
            $arguments[array_key_last($arguments)][] = $tokens[$i];
        }

        $result = [];
        foreach ($arguments as $position => $argument) {
            $named = ($argument[1] ?? null)?->text === ':';
            if ($named && in_array($argument[0]->text, ['table', 'update', 'delete'], true)) {
                $result[] = array_slice($argument, 2);
            } elseif (!$named && $position === 0) {
                $result[] = $argument;
            }
        }

        return $result;
    }

    /**
     * @param list<list<\PhpToken>> $arguments
     * @param array<string, string> $imports
     */
    private static function targetsStock(array $arguments, array $imports, string $method): bool
    {
        foreach ($arguments as $argument) {
            $first = $argument[0] ?? null;
            if ($first === null) {
                // update()/delete() ohne Ziel: QueryBuilder eines Repositories
                return $method !== 'insert';
            }
            if ($first->is(T_CONSTANT_ENCAPSED_STRING)) {
                $value = trim($first->text, '\'"`');
                if (preg_match('/^(' . self::STOCK_TABLES . ')$/i', $value) === 1
                    || (str_contains($value, '\\') && in_array(self::shortName($value, []), self::STOCK_ENTITIES, true))
                ) {
                    return true;
                }
            }
            if (($argument[1] ?? null)?->is(T_DOUBLE_COLON) === true
                && ($argument[2] ?? null)?->is(T_CLASS) === true
                && in_array(self::shortName($first->text, $imports), self::STOCK_ENTITIES, true)
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Klassenname ohne Namespace, Import-Aliase aufgelöst, klein geschrieben.
     *
     * @param array<string, string> $imports
     */
    private static function shortName(string $name, array $imports): string
    {
        $name = strtolower($name);
        $name = $imports[$name] ?? $name;

        return substr((string) strrchr('\\' . $name, '\\'), 1);
    }

    /**
     * @param list<\PhpToken> $tokens
     * @return array<string, string> Alias => voller Name, beides klein geschrieben
     */
    private static function imports(array $tokens): array
    {
        $imports = [];
        foreach ($tokens as $i => $token) {
            // Nur Import-Anweisungen, keine Traits und keine Closures mit use (...)
            if (!$token->is(T_USE) || !($tokens[$i + 1] ?? null)?->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
                continue;
            }
            for ($j = $i + 1; isset($tokens[$j]) && $tokens[$j]->text !== ';'; ++$j) {
                if ($tokens[$j]->is(T_AS) && isset($tokens[$j + 1])) {
                    $imports[strtolower($tokens[$j + 1]->text)] = strtolower($tokens[$j - 1]->text);
                }
            }
        }

        return $imports;
    }
}
