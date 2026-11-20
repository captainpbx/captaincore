<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Auth;

use CaptainPbx\CaptainCore\Module\ModuleCatalog;
use CaptainPbx\CaptainCore\Module\ModuleDependencyValidator;
use CaptainPbx\CaptainCore\Module\ModuleManifestParser;
use CaptainPbx\CaptainCore\Security\Authorizer;
use CaptainPbx\CaptainCore\Security\Identity;
use CaptainPbx\CaptainCore\Security\PermissionCatalog;
use CaptainPbx\CaptainCore\Database\Ulid;
use PHPUnit\Framework\TestCase;

final class AuthorizerTest extends TestCase
{
    public function testAnonymousCannotAndPlatformAdminCanDeclaredPermissions(): void
    {
        $catalog = new PermissionCatalog(new ModuleCatalog(
            function_exists('captain_modules_dir') ? captain_modules_dir() : dirname(__DIR__, 3) . '/captainpbx-modules',
            new ModuleManifestParser(),
            new ModuleDependencyValidator(),
        ));
        $authz = new Authorizer($catalog);
        $admin = new Identity(Ulid::generate(), 'admin', null, true, $catalog->all());
        $user = new Identity(Ulid::generate(), 'alice', null, false, ['auth.password.change']);

        self::assertFalse($authz->can(null, 'auth.password.change'));
        self::assertTrue($authz->can($admin, 'auth.password.change'));
        self::assertTrue($authz->can($admin, 'extensions.write'));
        self::assertFalse($authz->can($admin, 'not.a.real.permission'));
        self::assertTrue($authz->can($user, 'auth.password.change'));
        self::assertFalse($authz->can($user, 'extensions.write'));
        $view = new Identity(Ulid::generate(), 'audit', null, true, $catalog->all(), true);
        self::assertTrue($authz->can($view, 'extensions.read'));
        self::assertFalse($authz->can($view, 'extensions.write'));
        self::assertFalse($authz->can($view, 'extensions.portal_open'));
        $authz->authorize($admin, 'auth.login');
        $this->addToAssertionCount(1);
    }
}
