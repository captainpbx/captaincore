<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Modules;

use PHPUnit\Framework\TestCase;

final class ModuleCatalogTest extends TestCase
{
    private const REQUIRED_IDS = [
        'apitokens',
        'asterisk',
        'audit',
        'auth',
        'bulk',
        'businesshours',
        'callingpolicy',
        'captainai',
        'captaincode',
        'captainconnect',
        'captainforge',
        'captainimport',
        'captainremind',
        'captainshield',
        'captainsystem',
        'cdr',
        'certs',
        'conferences',
        'core',
        'developer-events',
        'devices',
        'directory',
        'endpointwatch',
        'extensions',
        'featurecodes',
        'groups',
        'inbound',
        'ivr',
        'logs',
        'moh',
        'onboarding',
        'outbound',
        'paging',
        'parking',
        'portal',
        'queuecommand',
        'queuereports',
        'queues',
        'recordings',
        'ringgroups',
        'settings',
        'sounds',
        'system',
        'systemwatch',
        'tenants',
        'trunks',
        'users',
        'vault',
        'voicemail',
        'webrtc',
    ];

    private const IMPLEMENTED_IDS = [
        'apitokens',
        'asterisk',
        'audit',
        'auth',
        'bulk',
        'businesshours',
        'callingpolicy',
        'captainai',
        'captaincode',
        'captainconnect',
        'captainforge',
        'captainimport',
        'captainremind',
        'captainshield',
        'captainsystem',
        'cdr',
        'certs',
        'conferences',
        'core',
        'devices',
        'directory',
        'endpointwatch',
        'extensions',
        'featurecodes',
        'groups',
        'inbound',
        'ivr',
        'logs',
        'moh',
        'onboarding',
        'outbound',
        'paging',
        'parking',
        'portal',
        'queuecommand',
        'queuereports',
        'queues',
        'recordings',
        'ringgroups',
        'settings',
        'sounds',
        'system',
        'systemwatch',
        'tenants',
        'trunks',
        'users',
        'vault',
        'voicemail',
        'webrtc',
    ];

    private const REQUIRED_KEYS = [
        'id',
        'name',
        'version',
        'description',
        'implemented',
        'core',
        'depends',
        'permissions',
        'api',
        'menu',
    ];

    public function testEveryFirstPartyModuleHasAValidCatalog(): void
    {
        $root = function_exists('captain_modules_dir') ? captain_modules_dir() : dirname(__DIR__, 3) . '/captainpbx-modules';
        $found = [];

        foreach (glob($root . '/*/module.json') ?: [] as $file) {
            $raw = file_get_contents($file);
            self::assertNotFalse($raw, $file);
            $data = json_decode($raw, true);
            self::assertIsArray($data, $file);
            self::assertSame(JSON_ERROR_NONE, json_last_error(), $file . ' ' . json_last_error_msg());

            foreach (self::REQUIRED_KEYS as $key) {
                self::assertArrayHasKey($key, $data, $file . ' missing ' . $key);
            }

            self::assertIsArray($data['depends']);
            self::assertIsArray($data['permissions']);
            self::assertIsArray($data['menu']);
            if (in_array($data['id'], self::IMPLEMENTED_IDS, true)) {
                self::assertTrue($data['implemented'], $data['id'] . ' is implemented');
            } else {
                self::assertFalse($data['implemented'], $data['id'] . ' is a future identity module');
            }
            self::assertArrayHasKey('prefix', $data['api']);
            self::assertMatchesRegularExpression('#^/api/v1/[a-z0-9-]+$#', (string) $data['api']['prefix']);

            foreach ($data['menu'] as $item) {
                self::assertIsArray($item);
                foreach (['id', 'label', 'category', 'order', 'path', 'permission'] as $menuKey) {
                    self::assertArrayHasKey($menuKey, $item, $file . ' menu item missing ' . $menuKey);
                }
                self::assertArrayNotHasKey('workspace', $item, $file . ' menu.workspace removed. Use scope only');
            }

            $dir = basename(dirname($file));
            self::assertSame($data['id'], $dir, $file . ' folder must match module.json id');
            self::assertMatchesRegularExpression('/^[a-z][a-z0-9-]*$/', $dir);
            $i18n = dirname($file) . '/i18n/en.json';
            self::assertFileExists($i18n, $data['id'] . ' needs i18n/en.json');
            $catalog = json_decode((string) file_get_contents($i18n), true);
            self::assertIsArray($catalog, $i18n);
            self::assertSame(JSON_ERROR_NONE, json_last_error(), $i18n);

            $found[] = $data['id'];
        }

        sort($found);
        $expected = self::REQUIRED_IDS;
        sort($expected);
        self::assertSame($expected, $found);
    }

    public function testPlatformPackModulesAreImplemented(): void
    {
        $root = function_exists('captain_modules_dir') ? captain_modules_dir() : dirname(__DIR__, 3) . '/captainpbx-modules';
        $core = json_decode((string) file_get_contents($root . '/core/module.json'), true);
        $auth = json_decode((string) file_get_contents($root . '/auth/module.json'), true);

        self::assertTrue($core['core']);
        self::assertTrue($auth['core']);
        self::assertTrue($core['implemented']);
        self::assertTrue($auth['implemented']);
        $tenants = json_decode((string) file_get_contents($root . '/tenants/module.json'), true);
        self::assertTrue($tenants['implemented']);
        self::assertTrue($tenants['core']);
        $users = json_decode((string) file_get_contents($root . '/users/module.json'), true);
        self::assertTrue($users['implemented']);
        self::assertTrue($users['core']);
        $system = json_decode((string) file_get_contents($root . '/system/module.json'), true);
        self::assertTrue($system['core']);
        self::assertNotContains('asterisk', $system['depends']);
        self::assertArrayHasKey('menuCategories', $core);
        self::assertNotEmpty($core['menuCategories']);
        $audio = null;
        foreach ($core['menuCategories'] as $cat) {
            if (($cat['id'] ?? '') === 'audio') {
                $audio = $cat;
                break;
            }
        }
        self::assertNotNull($audio);
        self::assertSame(22, $audio['order'] ?? null);
        $catIds = array_column($core['menuCategories'], 'id');
        self::assertContains('people', $catIds);
        self::assertContains('captain-ai', $catIds);
        self::assertContains('media', $catIds);
        self::assertContains('routes', $catIds);
        self::assertContains('platform', $catIds);
        self::assertContains('system', $catIds);
        self::assertNotContains('connectivity', $catIds);
        self::assertNotContains('administration', $catIds);
        $systemwatch = json_decode((string) file_get_contents($root . '/systemwatch/module.json'), true);
        self::assertTrue($systemwatch['core']);
        self::assertTrue($systemwatch['implemented']);
        self::assertSame(['core'], $systemwatch['depends']);
    }
}
