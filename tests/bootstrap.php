<?php

use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

if (method_exists(Dotenv::class, 'bootEnv')) {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

$databaseUrl = $_SERVER['DATABASE_URL'] ?? $_ENV['DATABASE_URL'] ?? '';
$databaseName = basename((string) parse_url((string) $databaseUrl, PHP_URL_PATH));
if (!str_ends_with($databaseName, '_test')) {
    throw new RuntimeException('Les tests MADAR exigent une base distincte dont le nom se termine par _test.');
}

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}
