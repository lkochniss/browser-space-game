<?php

declare(strict_types=1);

/** Start of run.php. */

if (getenv('APP_ENV') !== 'test') {
    fwrite(STDERR, "Run with APP_ENV=test: playthroughs never touch a saved game.\n");
    exit(1);
}
$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';
$_SERVER['APP_DEBUG'] = $_ENV['APP_DEBUG'] = '0';
ini_set('memory_limit', '1G');
require dirname(__DIR__) . '/bootstrap.php';
require __DIR__ . '/seeded_random.php';
