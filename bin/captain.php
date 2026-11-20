#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Captain - Captain Core control CLI (Symfony Console).
 * Prefer `bin/captain`. Direct: php bin/captain.php …
 */

use CaptainPbx\CaptainCore\Console\CaptainApplication;
use CaptainPbx\CaptainCore\Kernel;
use Symfony\Component\Dotenv\Dotenv;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

if (!getenv('CAPTAIN_MODULES_DIR')) {
    $sibling = dirname($root) . '/captainpbx-modules';
    putenv('CAPTAIN_MODULES_DIR=' . (is_dir($sibling) ? $sibling : '/opt/captainpbx/modules'));
    $_ENV['CAPTAIN_MODULES_DIR'] = getenv('CAPTAIN_MODULES_DIR');
    $_SERVER['CAPTAIN_MODULES_DIR'] = getenv('CAPTAIN_MODULES_DIR');
}

$envFile = $root . '/.env';
if (is_file($envFile)) {
    (new Dotenv())->bootEnv($envFile);
}

$env = $_SERVER['APP_ENV'] ?? $_ENV['APP_ENV'] ?? 'prod';
$debug = (bool) ($_SERVER['APP_DEBUG'] ?? $_ENV['APP_DEBUG'] ?? ($env !== 'prod'));

$kernel = new Kernel($env, $debug);
$application = new CaptainApplication($kernel);
$application->setName('captain');
$application->setVersion(trim((string) @file_get_contents(dirname(__DIR__) . '/VERSION')) ?: '1.0.0');
exit($application->run());
