#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * CaptainPBX CLI - Symfony Console application.
 * Prefer `bin/captain` (selects PHP). Direct: php bin/captain.php …
 *
 * Friendly:  captain modules list
 * Canonical: captain:modules:list
 * Modules:   modules/{id}/backend/console/*  #[AsCommand(name: 'captain:{module}:…')]
 */

use CaptainPbx\CaptainCore\Kernel;
use CaptainPbx\CaptainCore\Console\CaptainCliApplication;
use CaptainPbx\CaptainCore\Console\ModuleClassLoader;
use Symfony\Component\Dotenv\Dotenv;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

ModuleClassLoader::register($root . '/modules');

$envFile = $root . '/.env';
if (is_file($envFile)) {
    (new Dotenv())->bootEnv($envFile);
}

$env = $_SERVER['APP_ENV'] ?? $_ENV['APP_ENV'] ?? 'prod';
$debug = (bool) ($_SERVER['APP_DEBUG'] ?? $_ENV['APP_DEBUG'] ?? ($env !== 'prod'));

$kernel = new Kernel($env, $debug);
$application = new CaptainCliApplication($kernel);
$application->setName('captain');
$application->setVersion(trim((string) @file_get_contents(dirname(__DIR__) . '/VERSION')) ?: '1.0.0');
exit($application->run());
