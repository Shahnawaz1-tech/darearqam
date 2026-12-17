<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';

Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();

$environment = $_SERVER['APP_ENV'] ?? $_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: '';
$debug = $_SERVER['APP_DEBUG'] ?? $_ENV['APP_DEBUG'] ?? getenv('APP_DEBUG') ?: 'false';

if (strtolower((string) $environment) === 'production' && filter_var($debug, FILTER_VALIDATE_BOOLEAN)) {
    fwrite(STDERR, "APP_DEBUG must be false when APP_ENV=production.\n");
    exit(1);
}

fwrite(STDOUT, "Production debug configuration check passed.\n");
