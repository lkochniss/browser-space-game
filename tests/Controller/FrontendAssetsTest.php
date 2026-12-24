<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * T-035: Die Startseite lädt das gebaute Stylesheet und das JavaScript aus der Importmap.
 */
final class FrontendAssetsTest extends WebTestCase
{
    public function test_home_loads_the_built_stylesheet(): void
    {
        $client = static::createClient();
        $client->disableReboot();

        $links = $client->request('GET', '/')->filter('head link[rel="stylesheet"]');
        self::assertCount(1, $links);
        $href = (string) $links->attr('href');
        self::assertMatchesRegularExpression('#^/assets/styles/app-[\w-]+\.css$#', $href);

        $client->request('GET', $href);

        self::assertResponseIsSuccessful();
        $css = (string) $client->getInternalResponse()->getContent();
        $hint = 'Stylesheet nicht gebaut: php bin/console tailwind:build';
        // Die Quelle enthält nur den Import und @apply, erst der Build löst beides auf.
        self::assertStringNotContainsString('@import "tailwindcss"', $css, $hint);
        self::assertStringNotContainsString('@apply', $css, $hint);
        self::assertStringContainsString('--color-space', $css, $hint);
        self::assertStringContainsString('.break-all', $css, $hint);
    }

    public function test_home_has_an_importmap_with_stimulus_and_no_foreign_scripts(): void
    {
        $client = static::createClient();
        $client->disableReboot();

        $crawler = $client->request('GET', '/');

        $map = json_decode($crawler->filter('script[type="importmap"]')->text(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('app', $map['imports']);
        self::assertArrayHasKey('@hotwired/stimulus', $map['imports']);
        self::assertArrayHasKey('@symfony/stimulus-bundle', $map['imports']);
        self::assertCount(0, $crawler->filter('script[src^="http"], link[href^="http"]'));
    }
}
