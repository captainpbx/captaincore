<?php

declare(strict_types=1);

$root = dirname(__DIR__);

require $root . '/vendor/autoload.php';

use CaptainPbx\CaptainCore\Http\StatusDocument;
use CaptainPbx\CaptainCore\Module\ModuleCatalog;
use CaptainPbx\CaptainCore\Module\ModuleDependencyValidator;
use CaptainPbx\CaptainCore\Module\ModuleLoader;
use CaptainPbx\CaptainCore\Module\ModuleManifestParser;
use CaptainPbx\CaptainCore\Platform;

$fail = 0;
function captain_assert(string $msg, bool $ok): void
{
    global $fail;
    echo ($ok ? 'PASS  ' : 'FAIL  ') . $msg . PHP_EOL;
    if (!$ok) {
        $fail++;
    }
}

$expectedBooted = [
    'apitokens', 'asterisk', 'audit', 'auth', 'businesshours', 'callingpolicy', 'captainshield', 'captainsystem', 'cdr', 'certs', 'conferences', 'core', 'devices', 'directory', 'endpointwatch', 'extensions', 'featurecodes', 'groups', 'inbound', 'ivr', 'logs', 'moh', 'onboarding', 'outbound', 'paging', 'parking', 'portal', 'queuecommand', 'queuereports', 'queues', 'recordings', 'ringgroups', 'settings', 'sounds', 'system', 'systemwatch', 'tenants', 'trunks', 'users', 'voicemail', 'webrtc',
];

$p = new Platform();
captain_assert('name is CaptainPBX', $p->name() === 'CaptainPBX');
captain_assert('runtime user captain', $p->runtimeUser() === 'captain');
captain_assert('php foundation Symfony', $p->phpFoundation() === 'symfony');

$modulesDir = function_exists('captain_modules_dir') ? captain_modules_dir() : dirname($root) . '/captainpbx-modules';
$catalog = new ModuleCatalog(
    $modulesDir,
    new ModuleManifestParser(),
    new ModuleDependencyValidator(),
);
$loader = new ModuleLoader($catalog);
captain_assert('module loading enabled', $loader->isModuleLoadingEnabled());
captain_assert('discovered 42 catalogs', count($loader->discoveredIds()) === 42);
$booted = $loader->load();
captain_assert('booted all first-party modules', $booted === $expectedBooted);

$futureOk = ['developer-events'];
foreach ($catalog->all() as $manifest) {
    if ($manifest->implemented) {
        captain_assert($manifest->id . ' implemented', true);
        $php = glob($manifest->path . '/backend/Module.php') ?: [];
        captain_assert($manifest->id . ' has Module.php', $php !== []);
    } else {
        captain_assert($manifest->id . ' future module', in_array($manifest->id, $futureOk, true));
    }
}

$doc = StatusDocument::fromPlatform($p, $loader)->toArray();
captain_assert('status identity', $doc['name'] === 'CaptainPBX' && $doc['phase'] === $p->phase());
captain_assert('status identifier ulid-char26', $doc['database']['identifier'] === 'ulid-char26');
captain_assert('status isolation tenant_id', $doc['database']['isolation'] === 'shared_schema_tenant_id');
captain_assert('status booted all', $doc['modules_booted'] === $expectedBooted);
captain_assert('csrf enabled', $doc['security']['csrf'] === true);
captain_assert('sso not implemented', $doc['security']['sso_implemented'] === false);
captain_assert('tenancy session_and_header', $doc['tenancy']['resolver'] === 'session_and_header');

echo PHP_EOL . ($fail === 0 ? 'CaptainPBX smoke: PASS' : "CaptainPBX smoke: FAIL ($fail)") . PHP_EOL;
exit($fail === 0 ? 0 : 1);
