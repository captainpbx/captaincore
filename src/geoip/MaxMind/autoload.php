<?php
/**
 * Minimal PSR-4 autoloader for vendored MaxMind DB Reader (Apache-2.0).
 * @see https://github.com/maxmind/MaxMind-DB-Reader-php
 */
spl_autoload_register(function ($class) {
	$prefix = 'MaxMind\\';
	if (strpos($class, $prefix) !== 0) {
		return;
	}
	$rel = str_replace('\\', '/', substr($class, strlen($prefix)));
	$file = __DIR__ . '/' . $rel . '.php';
	if (is_readable($file)) {
		require_once $file;
	}
});
