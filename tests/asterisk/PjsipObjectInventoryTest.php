<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Asterisk;

use CaptainPbx\CaptainCore\Asterisk\PjsipObjectInventory;
use PHPUnit\Framework\TestCase;

final class PjsipObjectInventoryTest extends TestCase
{
    public function testParsesEndpointAorAuthAndIgnoresTransport(): void
    {
        $conf = <<<'CONF'
; CaptainPBX generated PJSIP - do not edit

[transport-udp]
type=transport
protocol=udp

[1003_at_rrd.captain-auth]
type=auth
username=1003

[1003@rrd.captain]
type=aor
max_contacts=5

[1003@rrd.captain]
type=endpoint
auth=1003_at_rrd.captain-auth
aors=1003@rrd.captain
mailboxes=1003@vm-rrd
CONF;
        $objects = PjsipObjectInventory::objects($conf);
        self::assertSame(
            [
                ['type' => 'auth', 'id' => '1003_at_rrd.captain-auth'],
                ['type' => 'aor', 'id' => '1003@rrd.captain'],
                ['type' => 'endpoint', 'id' => '1003@rrd.captain'],
            ],
            $objects,
        );
    }

    public function testRemovedIsOldDomainIdentitiesOnly(): void
    {
        $old = "[1003@rrd.captain]\ntype=endpoint\n\n[1003@rrd.captain]\ntype=aor\n\n[1003_at_rrd.captain-auth]\ntype=auth\n";
        $new = "[1003@rrd.testing.captain.com]\ntype=endpoint\n\n[1003@rrd.testing.captain.com]\ntype=aor\n\n[1003_at_rrd.testing.captain.com-auth]\ntype=auth\n";
        $removed = PjsipObjectInventory::removed($old, $new);
        self::assertSame(
            [
                ['type' => 'endpoint', 'id' => '1003@rrd.captain'],
                ['type' => 'aor', 'id' => '1003@rrd.captain'],
                ['type' => 'auth', 'id' => '1003_at_rrd.captain-auth'],
            ],
            $removed,
        );
        self::assertSame([], PjsipObjectInventory::removed($new, $new));
    }

    public function testStaleForReloadRecreatesAnonymousEndpoints(): void
    {
        $blob = "[anonymous]\ntype=endpoint\ncontext=captain-anonymous\n\n[anonymous@acme.sip.example.com]\ntype=endpoint\ncontext=tenant-acme-from-pstn\n\n[1001@acme.sip.example.com]\ntype=endpoint\n";
        $want = [
            ['type' => 'endpoint', 'id' => 'anonymous'],
            ['type' => 'endpoint', 'id' => 'anonymous@acme.sip.example.com'],
        ];
        self::assertSame($want, PjsipObjectInventory::staleForReload('', $blob));
    }

    public function testChangedDetectsRegistrationFieldUpdates(): void
    {
        $old = "[trunk-a-reg]\ntype=registration\nline=no\nendpoint=trunk-a\n";
        $new = "[trunk-a-reg]\ntype=registration\nline=yes\nendpoint=trunk-a\noutbound_proxy=sip:45.32.221.150\n";
        self::assertSame(
            [['type' => 'registration', 'id' => 'trunk-a-reg']],
            PjsipObjectInventory::changed($old, $new),
        );
        self::assertSame([], PjsipObjectInventory::changed($new, $new));
    }

    public function testStaleForReloadAlwaysRecreatesEveryTrunkObjectNotPhones(): void
    {
        $blob = "[trunk-a]\ntype=aor\nqualify_frequency=0\n\n[trunk-a]\ntype=endpoint\nforce_rport=no\n\n[1001@t]\ntype=endpoint\nforce_rport=yes\n\n[1001@t]\ntype=aor\nqualify_frequency=0\n\n[trunk-a-reg]\ntype=registration\nexpiration=3600\n\n[trunk-a-identify]\ntype=identify\nendpoint=trunk-a\n";
        $want = [
            ['type' => 'aor', 'id' => 'trunk-a'],
            ['type' => 'endpoint', 'id' => 'trunk-a'],
            ['type' => 'registration', 'id' => 'trunk-a-reg'],
            ['type' => 'identify', 'id' => 'trunk-a-identify'],
        ];
        self::assertSame($want, PjsipObjectInventory::staleForReload('', $blob));
        self::assertSame($want, PjsipObjectInventory::staleForReload($blob, $blob));
    }

    public function testRetireIdentityIncludesAuthSection(): void
    {
        self::assertSame(
            [
                ['type' => 'endpoint', 'id' => '1003@rrd.captain'],
                ['type' => 'aor', 'id' => '1003@rrd.captain'],
                ['type' => 'auth', 'id' => '1003_at_rrd.captain-auth'],
            ],
            PjsipObjectInventory::retireIdentity('1003@rrd.captain'),
        );
    }

    public function testDestroyCommandsUnregisterRegistrationBeforeEndpoint(): void
    {
        $cmds = PjsipObjectInventory::destroyCommands([
            ['type' => 'endpoint', 'id' => 'trunk-acme-abcdefghij'],
            ['type' => 'aor', 'id' => 'trunk-acme-abcdefghij'],
            ['type' => 'auth', 'id' => 'trunk-acme-abcdefghij-auth'],
            ['type' => 'identify', 'id' => 'trunk-acme-abcdefghij-identify'],
            ['type' => 'registration', 'id' => 'trunk-acme-abcdefghij-reg'],
        ]);
        self::assertSame(
            [
                'pjsip send unregister trunk-acme-abcdefghij-reg',
                'pjsip destroy registration trunk-acme-abcdefghij-reg',
                'pjsip destroy identify trunk-acme-abcdefghij-identify',
                'pjsip destroy endpoint trunk-acme-abcdefghij',
                'pjsip destroy aor trunk-acme-abcdefghij',
                'pjsip destroy auth trunk-acme-abcdefghij-auth',
            ],
            $cmds,
        );
    }

    public function testRemovedRequiresPjsipModuleReloadForTrunksNotPhones(): void
    {
        self::assertTrue(PjsipObjectInventory::removedRequiresPjsipModuleReload([
            ['type' => 'endpoint', 'id' => 'trunk-acme-abcdefghij'],
        ]));
        self::assertTrue(PjsipObjectInventory::removedRequiresPjsipModuleReload([
            ['type' => 'endpoint', 'id' => 'anonymous@acme.sip.example.com'],
        ]));
        self::assertFalse(PjsipObjectInventory::removedRequiresPjsipModuleReload([
            ['type' => 'endpoint', 'id' => '1001@acme.sip.example.com'],
        ]));
    }

    public function testLiveOrphansFindsDeletedTrunkStillLoaded(): void
    {
        $next = "[trunk-keep-keepkeepke]\ntype=endpoint\n\n[trunk-keep-keepkeepke]\ntype=aor\n";
        $orphans = PjsipObjectInventory::liveOrphans(
            $next,
            ['trunk-gone-gonegonego', '1001@acme.sip.example.com', 'trunk-keep-keepkeepke'],
            ['trunk-gone-gonegonego-reg'],
        );
        self::assertSame(
            [
                ['type' => 'endpoint', 'id' => 'trunk-gone-gonegonego'],
                ['type' => 'aor', 'id' => 'trunk-gone-gonegonego'],
                ['type' => 'auth', 'id' => 'trunk-gone-gonegonego-auth'],
                ['type' => 'identify', 'id' => 'trunk-gone-gonegonego-identify'],
                ['type' => 'registration', 'id' => 'trunk-gone-gonegonego-reg'],
            ],
            $orphans,
        );
    }

    public function testGeneratedEndpointsMissingFromLiveWhenSorceryEmpty(): void
    {
        $next = "[1001@acme.sip.example.com]\ntype=endpoint\n\n[1001@acme.sip.example.com]\ntype=aor\n";
        self::assertTrue(PjsipObjectInventory::generatedEndpointsMissingFromLive($next, []));
        self::assertTrue(PjsipObjectInventory::generatedEndpointsMissingFromLive($next, ['trunk-only']));
        self::assertFalse(PjsipObjectInventory::generatedEndpointsMissingFromLive($next, ['1001@acme.sip.example.com']));
        self::assertFalse(PjsipObjectInventory::generatedEndpointsMissingFromLive('', []));
        $both = $next . "\n[1001-2@acme.sip.example.com]\ntype=endpoint\n";
        self::assertTrue(PjsipObjectInventory::generatedEndpointsMissingFromLive($both, ['1001@acme.sip.example.com']));
    }

    public function testNewBrowserPhoneRequiresPjsipModuleReload(): void
    {
        $desk = "[1001@acme.sip.example.com]\ntype=endpoint\n\n[1001_at_acme.sip.example.com-auth]\ntype=auth\npassword=aaa\n";
        $withBrowser = $desk . "\n[1001-2@acme.sip.example.com]\ntype=endpoint\n\n[1001-2_at_acme.sip.example.com-auth]\ntype=auth\npassword=bbb\n";
        self::assertFalse(PjsipObjectInventory::phoneAuthNeedsModuleReload($desk, $desk));
        self::assertTrue(PjsipObjectInventory::phoneAuthNeedsModuleReload($desk, $withBrowser));
        $rotated = "[1001@acme.sip.example.com]\ntype=endpoint\n\n[1001_at_acme.sip.example.com-auth]\ntype=auth\npassword=ccc\n";
        self::assertTrue(PjsipObjectInventory::phoneAuthNeedsModuleReload($desk, $rotated));
    }
}
