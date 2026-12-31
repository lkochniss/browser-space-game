<?php

declare(strict_types=1);

namespace App\Tests\Stargate;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/** T-386: Der Begriff heißt überall "Wohnraum-Grenze". */
final class HousingLimitTermTest extends TestCase
{
    public function test_no_source_template_or_wiki_page_says_hub_grenze(): void
    {
        $root = dirname(__DIR__, 2);
        $found = [];
        $wiki = '';
        foreach (['src', 'templates', 'assets/controllers', 'docs/wiki'] as $directory) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $path = substr($file->getPathname(), strlen($root) + 1);
                // Versionsgeschichte darf den alten Begriff nennen.
                if (str_starts_with($path, 'docs/wiki/versionen/') || $path === 'docs/wiki/Changelog.md') {
                    continue;
                }
                $content = (string) file_get_contents($file->getPathname());
                if (preg_match('/HUB[-\s]?Grenze/iu', $content) === 1) {
                    $found[] = $path;
                }
                $wiki .= $directory === 'docs/wiki' ? $content : '';
            }
        }

        self::assertSame([], $found);
        self::assertStringContainsString('Wohnraum-Grenze', $wiki);
    }
}
