<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\I18n;

use CaptainPbx\Tests\Support\ApiTestCase;
use CaptainPbx\CaptainCore\Database\Repository\RecordsFactory;
use CaptainPbx\CaptainCore\I18n\Catalog;
use CaptainPbx\CaptainCore\I18n\Console\CheckCommand;
use Symfony\Component\Console\Tester\CommandTester;

final class I18nHttpTest extends ApiTestCase
{
    public function testAnonymousGetReturnsEnglishCatalogs(): void
    {
        $body = $this->api('GET', '/api/v1/framework/i18n');
        self::assertResponseIsSuccessful();
        self::assertSame('en', $body['locale'] ?? null);
        self::assertSame('ltr', $body['dir'] ?? null);
        self::assertIsArray($body['locales'] ?? null);
        $ids = array_column($body['locales'], 'id');
        self::assertContains('en', $ids);
        self::assertContains('es', $ids);
        self::assertContains('de', $ids);
        self::assertContains('it', $ids);
        self::assertContains('fr', $ids);
        self::assertContains('zh-CN', $ids);
        self::assertContains('pt-BR', $ids);
        self::assertContains('he', $ids);
        $byId = [];
        foreach ($body['locales'] as $row) {
            if (is_array($row) && is_string($row['id'] ?? null)) {
                $byId[$row['id']] = $row;
            }
        }
        self::assertSame('ltr', $byId['he']['dir'] ?? null);
        self::assertSame('עברית', $byId['he']['native'] ?? null);
        self::assertIsArray($body['catalogs']['captaincore'] ?? null);
        self::assertSame('Loading…', $body['catalogs']['captaincore']['loading'] ?? null);
        self::assertSame('Welcome to {{title}}', $body['catalogs']['auth']['welcome'] ?? null);
        self::assertSame('Save & enable', $body['catalogs']['captainshield']['action.save_amp_enable'] ?? null);
        self::assertSame('Teams', $body['catalogs']['groups']['nav.groups'] ?? null);
        self::assertSame('Home', $body['catalogs']['core']['nav.category.home'] ?? null);
        self::assertSame('Media', $body['catalogs']['core']['nav.category.media'] ?? null);
        self::assertSame('Routes', $body['catalogs']['core']['nav.category.routes'] ?? null);
        self::assertArrayNotHasKey('nav.category.connectivity', $body['catalogs']['core']);
        self::assertSame('Platform', $body['catalogs']['core']['nav.category.platform'] ?? null);
        self::assertSame('System', $body['catalogs']['core']['nav.category.system'] ?? null);
        self::assertSame('en', $body['appliance_locale'] ?? null);
        self::assertSame('appliance', $body['source'] ?? null);
    }

    public function testSpanishLocaleIsSelectableAndLoadsCatalogs(): void
    {
        $this->createPlatformAdmin();
        $login = $this->login('admin', 'correct-horse-battery');
        $csrf = (string) $login['csrf'];

        $saved = $this->api('PUT', '/api/v1/captainsystem', [
            'timezone' => 'UTC',
            'language' => 'es',
        ], [], $csrf);
        self::assertResponseIsSuccessful();
        self::assertSame('es', $saved['captainsystem']['language'] ?? null);

        $body = $this->api('GET', '/api/v1/framework/i18n');
        self::assertResponseIsSuccessful();
        self::assertSame('es', $body['locale'] ?? null);
        self::assertSame('Cargando…', $body['catalogs']['captaincore']['loading'] ?? null);
        self::assertSame('Bienvenido a {{title}}', $body['catalogs']['auth']['welcome'] ?? null);
        self::assertSame('Equipos', $body['catalogs']['groups']['nav.groups'] ?? null);
        self::assertSame('Captain Watch', $body['catalogs']['systemwatch']['nav.systemwatch'] ?? null);
        self::assertSame('Inicio', $body['catalogs']['core']['nav.category.home'] ?? null);
    }

    public function testUserLanguagePreferenceOverridesApplianceWithoutChangingIt(): void
    {
        $this->createPlatformAdmin();
        $login = $this->login('admin', 'correct-horse-battery');
        $csrf = (string) $login['csrf'];

        $before = $this->api('GET', '/api/v1/captainsystem');
        self::assertSame('en', $before['captainsystem']['language'] ?? null);

        $saved = $this->api('PUT', '/api/v1/auth/preferences', ['language' => 'es'], [], $csrf);
        self::assertResponseIsSuccessful();
        self::assertSame('es', $saved['preferences']['language'] ?? null);

        $body = $this->api('GET', '/api/v1/framework/i18n');
        self::assertResponseIsSuccessful();
        self::assertSame('es', $body['locale'] ?? null);
        self::assertSame('en', $body['appliance_locale'] ?? null);
        self::assertSame('user', $body['source'] ?? null);
        self::assertSame('Cargando…', $body['catalogs']['captaincore']['loading'] ?? null);

        $captain = $this->api('GET', '/api/v1/captainsystem');
        self::assertSame('en', $captain['captainsystem']['language'] ?? null);

        $cleared = $this->api('PUT', '/api/v1/auth/preferences', ['language' => ''], [], $csrf);
        self::assertResponseIsSuccessful();
        self::assertSame('', $cleared['preferences']['language'] ?? null);
        $again = $this->api('GET', '/api/v1/framework/i18n');
        self::assertSame('en', $again['locale'] ?? null);
        self::assertSame('appliance', $again['source'] ?? null);

        $bad = $this->api('PUT', '/api/v1/auth/preferences', ['language' => 'zz'], [], $csrf);
        self::assertSame(422, $this->client->getResponse()->getStatusCode());
        self::assertSame('validation', $bad['error'] ?? null);
    }

    public function testLiveJsonDropIsPickedUpOnNextRead(): void
    {
        $root = sys_get_temp_dir() . '/captain-i18n-' . bin2hex(random_bytes(4));
        $captaincore = $root . '/captaincore';
        $modules = $root . '/modules';
        self::assertTrue(mkdir($captaincore, 0777, true));
        self::assertTrue(mkdir($modules . '/demo/i18n', 0777, true));
        file_put_contents($captaincore . '/en.json', json_encode(['loading' => 'Loading…'], JSON_THROW_ON_ERROR));
        file_put_contents(
            $captaincore . '/locales.json',
            json_encode(['locales' => [['id' => 'en', 'name' => 'English', 'native' => 'English', 'dir' => 'ltr']]], JSON_THROW_ON_ERROR),
        );
        file_put_contents($modules . '/demo/i18n/en.json', json_encode(['nav.label' => 'Save &amp; enable'], JSON_THROW_ON_ERROR));

        $catalog = new Catalog(
            $captaincore,
            $modules,
            static::getContainer()->get(RecordsFactory::class),
            new \CaptainPbx\CaptainCore\I18n\NullUiLocaleOverride(),
        );
        self::assertSame(['en'], array_column($catalog->locales(), 'id'));
        self::assertSame('Save & enable', $catalog->trans('nav.label', [], 'demo', 'en'));

        file_put_contents($captaincore . '/hi.json', json_encode(['loading' => 'Loading (hi)'], JSON_THROW_ON_ERROR));
        clearstatcache();
        self::assertContains('hi', array_column($catalog->locales(), 'id'));
        self::assertSame('Loading (hi)', $catalog->trans('loading', [], 'captaincore', 'hi'));
    }

    public function testCheckCommandAcceptsTreeCatalogs(): void
    {
        $command = new CheckCommand(
            dirname(__DIR__, 2) . '/i18n',
            function_exists('captain_modules_dir') ? captain_modules_dir() : dirname(__DIR__, 3) . '/captainpbx-modules',
        );
        $tester = new CommandTester($command);
        $status = $tester->execute([]);
        self::assertSame(0, $status, $tester->getDisplay());
    }
}
