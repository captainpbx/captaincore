<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Modules;

use CaptainPbx\CaptainCore\Http\StatusDocument;
use CaptainPbx\CaptainCore\Module\ModuleCatalog;
use CaptainPbx\CaptainCore\Module\ModuleDependencyValidator;
use CaptainPbx\CaptainCore\Module\ModuleLoader;
use CaptainPbx\CaptainCore\Module\ModuleManifestParser;
use CaptainPbx\CaptainCore\Platform;
use PHPUnit\Framework\TestCase;

final class ModuleDiscoveryTest extends TestCase
{
    public function testDiscoversCatalogsAndBootsImplementedModules(): void
    {
        $catalog = new ModuleCatalog(
            function_exists('captain_modules_dir') ? captain_modules_dir() : dirname(__DIR__, 3) . '/captainpbx-modules',
            new ModuleManifestParser(),
            new ModuleDependencyValidator(),
        );
        $loader = new ModuleLoader($catalog);

        self::assertCount(50, $catalog->all());
        self::assertCount(49, $catalog->implemented());
        $implemented = array_map(static fn ($m) => $m->id, $catalog->implemented());
        self::assertSame([
            'apitokens', 'asterisk', 'audit', 'auth', 'bulk', 'businesshours', 'callingpolicy', 'captainai', 'captaincode', 'captainconnect', 'captainforge', 'captainimport', 'captainremind', 'captainshield', 'captainsystem', 'cdr', 'certs', 'conferences', 'core', 'devices', 'directory', 'endpointwatch', 'extensions', 'featurecodes', 'groups', 'inbound', 'ivr', 'logs', 'moh', 'onboarding', 'outbound', 'paging', 'parking', 'portal', 'queuecommand', 'queuereports', 'queues', 'recordings', 'ringgroups', 'settings', 'sounds', 'system', 'systemwatch', 'tenants', 'trunks', 'users', 'vault', 'voicemail', 'webrtc',
        ], $implemented);
        self::assertNotContains('ldap', $catalog->ids());
        self::assertNotContains('sso', $catalog->ids());
        self::assertContains('voicemail', $catalog->ids());
        self::assertNotContains('transcription', $catalog->ids());
        self::assertContains('certs', $catalog->ids());
        self::assertContains('webrtc', $catalog->ids());
        self::assertContains('portal', $catalog->ids());
        self::assertNotContains('mediavault', $catalog->ids());
        self::assertContains('developer-events', $catalog->ids());
        self::assertContains('ivr', $catalog->ids());
        self::assertContains('extensions', $loader->discoveredIds());
        self::assertSame($implemented, $loader->load());
        self::assertSame($implemented, $loader->bootedIds());
        self::assertTrue($loader->isModuleLoadingEnabled());
    }

    public function testStatusDocumentSeparatesDiscoveredFromBooted(): void
    {
        $catalog = new ModuleCatalog(
            function_exists('captain_modules_dir') ? captain_modules_dir() : dirname(__DIR__, 3) . '/captainpbx-modules',
            new ModuleManifestParser(),
            new ModuleDependencyValidator(),
        );
        $payload = StatusDocument::fromPlatform(new Platform(), new ModuleLoader($catalog))->toArray();

        self::assertSame('phase-16', $payload['phase']);
        self::assertNotEmpty($payload['modules_discovered']);
        self::assertSame([
            'apitokens', 'asterisk', 'audit', 'auth', 'bulk', 'businesshours', 'callingpolicy', 'captainai', 'captaincode', 'captainconnect', 'captainforge', 'captainimport', 'captainremind', 'captainshield', 'captainsystem', 'cdr', 'certs', 'conferences', 'core', 'devices', 'directory', 'endpointwatch', 'extensions', 'featurecodes', 'groups', 'inbound', 'ivr', 'logs', 'moh', 'onboarding', 'outbound', 'paging', 'parking', 'portal', 'queuecommand', 'queuereports', 'queues', 'recordings', 'ringgroups', 'settings', 'sounds', 'system', 'systemwatch', 'tenants', 'trunks', 'users', 'vault', 'voicemail', 'webrtc',
        ], $payload['modules_booted']);
        self::assertTrue($payload['module_loading']);
        self::assertFalse($payload['security']['sso_implemented']);
        self::assertSame('session_and_header', $payload['tenancy']['resolver']);
    }

    public function testCallingPolicyMigratesAfterGroups(): void
    {
        $validator = new ModuleDependencyValidator();
        $catalog = new ModuleCatalog(
            function_exists('captain_modules_dir') ? captain_modules_dir() : dirname(__DIR__, 3) . '/captainpbx-modules',
            new ModuleManifestParser(),
            $validator,
        );
        $order = $validator->sortedIds($catalog->all());
        $groups = array_search('groups', $order, true);
        $policy = array_search('callingpolicy', $order, true);
        self::assertNotFalse($groups);
        self::assertNotFalse($policy);
        self::assertLessThan($policy, $groups, 'callingpolicy ALTER groups_groups must run after groups 001');
    }
}
