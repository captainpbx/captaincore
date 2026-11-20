<?php

declare(strict_types=1);

/**
 * Map PascalCase namespaces onto lowercase directories.
 * Class files stay PascalCase (AuthController.php). Directories are lowercase (http/).
 */
function captain_repo_root(): string
{
    return dirname(__DIR__);
}

function captain_modules_dir(): string
{
    foreach (['CAPTAIN_MODULES_DIR'] as $key) {
        $env = getenv($key);
        if (is_string($env) && $env !== '' && is_dir($env)) {
            return rtrim($env, '/');
        }
    }
    $bundled = captain_repo_root() . '/modules';
    if (is_dir($bundled)) {
        return $bundled;
    }
    $sibling = dirname(captain_repo_root()) . '/captainpbx-modules';
    if (is_dir($sibling)) {
        return $sibling;
    }
    if (is_dir('/opt/captainpbx/modules')) {
        return '/opt/captainpbx/modules';
    }

    return $sibling;
}

/**
 * Extra module folders read after the main one (for example a separate folder of add-on modules),
 * from CAPTAIN_EXTRA_MODULES_DIRS, a colon-separated list. Without it only the main folder is used.
 *
 * @return list<string>
 */
function captain_extra_module_roots(): array
{
    $roots = [];
    $env = getenv('CAPTAIN_EXTRA_MODULES_DIRS');
    if (is_string($env) && $env !== '') {
        foreach (explode(':', $env) as $dir) {
            $dir = rtrim(trim($dir), '/');
            if ($dir !== '' && is_dir($dir)) {
                $roots[] = $dir;
            }
        }
    }

    return $roots;
}

/**
 * Module id => folder for a modules folder. When that folder is the main one, the extra folders are
 * added after it; an id already found keeps its first folder.
 *
 * @return array<string, string>
 */
function captain_module_dirs_in(string $modulesDirectory): array
{
    static $cache = [];
    $key = $modulesDirectory . '|' . (string) getenv('CAPTAIN_EXTRA_MODULES_DIRS');
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    $roots = [rtrim($modulesDirectory, '/')];
    $main = realpath(captain_modules_dir());
    if ($main !== false && realpath($modulesDirectory) === $main) {
        $roots = [...$roots, ...captain_extra_module_roots()];
    }
    $dirs = [];
    foreach ($roots as $root) {
        $found = glob($root . '/*', GLOB_ONLYDIR) ?: [];
        sort($found, SORT_STRING);
        foreach ($found as $dir) {
            $id = basename($dir);
            if (!isset($dirs[$id])) {
                $dirs[$id] = $dir;
            }
        }
    }
    ksort($dirs, SORT_STRING);

    return $cache[$key] = $dirs;
}

function captain_class_to_path(string $class): ?string
{
    $root = captain_repo_root();

    if (str_starts_with($class, 'CaptainPbx\\CaptainCore\\')) {
        $rel = substr($class, strlen('CaptainPbx\\CaptainCore\\'));
        // Kernel lives in app/src
        if ($rel === 'Kernel' || str_starts_with($rel, 'Kernel\\')) {
            $path = captain_namespace_file($root . '/app/src', $rel);
            if ($path !== null) {
                return $path;
            }
        }

        return captain_namespace_file($root . '/src', $rel);
    }

    if (str_starts_with($class, 'CaptainPbx\\Modules\\')) {
        return captain_module_class_to_path(captain_modules_dir(), $class);
    }

    if (str_starts_with($class, 'CaptainPbx\\Tests\\')) {
        return captain_namespace_file($root . '/tests', substr($class, strlen('CaptainPbx\\Tests\\')));
    }

    return null;
}

function captain_module_class_to_path(string $modulesDirectory, string $class): ?string
{
    $prefix = 'CaptainPbx\\Modules\\';
    if (!str_starts_with($class, $prefix)) {
        return null;
    }

    $relative = substr($class, strlen($prefix));
    $parts = explode('\\', $relative);
    if (count($parts) < 2) {
        return null;
    }
    $module = strtolower((string) array_shift($parts));
    $dir = captain_module_dirs_in($modulesDirectory)[$module] ?? rtrim($modulesDirectory, '/') . '/' . $module;

    return captain_namespace_file($dir . '/backend', implode('\\', $parts));
}

function captain_namespace_file(string $base, string $relativeNs): ?string
{
    $parts = explode('\\', $relativeNs);
    $file = array_pop($parts);
    if ($file === null || $file === '') {
        return null;
    }
    $path = rtrim($base, '/');
    foreach ($parts as $dir) {
        $path .= '/' . strtolower($dir);
    }
    $path .= '/' . $file . '.php';

    return is_file($path) ? $path : null;
}

function captain_php_fqcn(string $file): ?string
{
    $src = (string) file_get_contents($file);
    if (!preg_match('/^\s*namespace\s+([A-Za-z0-9_\\\\]+)\s*;/m', $src, $ns)) {
        return null;
    }
    if (!preg_match('/^(?:final\s+|abstract\s+|readonly\s+)*(?:class|interface|enum|trait)\s+(\w+)/m', $src, $cl)) {
        return null;
    }

    return $ns[1] . '\\' . $cl[1];
}

/**
 * @param list<string> $exclude Relative file or directory suffixes (directories end with /)
 * @return list<string> Concrete class FQCNs
 */
function captain_php_classes_in(string $directory, array $exclude = []): array
{
    if (!is_dir($directory)) {
        return [];
    }

    $classes = [];
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
    );
    $root = rtrim(str_replace('\\', '/', $directory), '/') . '/';
    foreach ($it as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }
        $path = str_replace('\\', '/', $file->getPathname());
        $rel = str_starts_with($path, $root) ? substr($path, strlen($root)) : $path;
        if (captain_path_excluded($rel, $exclude)) {
            continue;
        }
        $fqcn = captain_php_fqcn($path);
        if ($fqcn === null) {
            continue;
        }
        require_once $path;
        if (!class_exists($fqcn, false)) {
            continue;
        }
        $ref = new ReflectionClass($fqcn);
        if ($ref->isInterface() || $ref->isTrait() || $ref->isAbstract() || $ref->isEnum()) {
            continue;
        }
        $classes[] = $fqcn;
    }

    return $classes;
}

/**
 * @param list<string> $exclude
 */
function captain_path_excluded(string $relative, array $exclude): bool
{
    $relative = str_replace('\\', '/', $relative);
    foreach ($exclude as $ex) {
        $ex = str_replace('\\', '/', $ex);
        if (str_ends_with($ex, '/')) {
            if (str_starts_with($relative, $ex)) {
                return true;
            }
        } elseif ($relative === $ex) {
            return true;
        }
    }

    return false;
}

spl_autoload_register(static function (string $class): void {
    $path = captain_class_to_path($class);
    if ($path !== null) {
        require $path;
    }
});

// Vendored MaxMind DB Reader (Apache-2.0) under src/geoip/MaxMind - format library only.
$captainMaxMindAutoload = captain_repo_root() . '/src/geoip/MaxMind/autoload.php';
if (is_readable($captainMaxMindAutoload)) {
    require_once $captainMaxMindAutoload;
}
