<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Events;

use CaptainPbx\CaptainCore\Database\Ulid;
use CaptainPbx\CaptainCore\Events\CelNormalizer;
use CaptainPbx\CaptainCore\Events\CelRow;
use CaptainPbx\CaptainCore\Tenancy\NullTenantLookup;
use CaptainPbx\CaptainCore\Tenancy\TenantLookup;
use PHPUnit\Framework\TestCase;

final class CelNormalizerTest extends TestCase
{
    public function testParsesTenantHintsFromChannelAndContext(): void
    {
        self::assertSame('test1', CelNormalizer::slugFromContext('tenant-test1-from-internal'));
        self::assertSame(
            'test1.sip.example.com',
            CelNormalizer::domainFromChannel('PJSIP/1001-2@test1.sip.example.com-00000000'),
        );
        self::assertSame('acme.sip.example.com', CelNormalizer::sipFromUserfield('sip=acme.sip.example.com;dir=internal'));
    }

    public function testResolvesTenantFromContextWhenAccountcodeEmpty(): void
    {
        $tid = Ulid::generate();
        $tenants = new class($tid) implements TenantLookup {
            public function __construct(private readonly string $id)
            {
            }

            public function exists(string $tenantId): bool
            {
                return $tenantId === $this->id;
            }

            public function slug(string $tenantId): ?string
            {
                return $tenantId === $this->id ? 'test1' : null;
            }

            public function name(string $tenantId): ?string
            {
                return $this->slug($tenantId);
            }

            public function sipDomain(string $tenantId): ?string
            {
                return $tenantId === $this->id ? 'test1.sip.example.com' : null;
            }

            public function idBySlugOrDomain(string $host): ?string
            {
                return in_array(strtolower($host), ['test1', 'test1.sip.example.com'], true) ? $this->id : null;
            }

            public function license(string $tenantId): array
            {
                return (new NullTenantLookup())->license($tenantId);
            }

            public function activeTenants(): array
            {
                return [];
            }
        };
        $n = new CelNormalizer($tenants);
        $row = new CelRow(1, 'CHAN_START', 'u1', 'u1', '1001', '1002', 'PJSIP/1001-2@test1.sip.example.com-00000000', '', '2026-09-10 12:00:00', [
            'Context' => 'tenant-test1-from-internal',
        ]);
        $event = $n->normalize($row);
        self::assertNotNull($event);
        self::assertSame('call.started', $event->type);
        self::assertSame($tid, $event->tenantId);
        $stream = $n->normalize(new CelRow(2, 'STREAM_BEGIN', 'u1', 'u1', '1001', '1002', 'PJSIP/1001-2@test1.sip.example.com-00000000', $tid, '2026-09-10 12:00:01', []));
        self::assertNotNull($stream);
        self::assertSame('call.stream_start', $stream->type);
    }

    public function testMapsCelNamesToReportingTypes(): void
    {
        self::assertSame('call.started', CelNormalizer::domainType('CHAN_START'));
        self::assertSame('call.answered', CelNormalizer::domainType('ANSWER'));
        self::assertSame('call.stream_start', CelNormalizer::domainType('STREAM_BEGIN'));
        self::assertSame('call.stream_end', CelNormalizer::domainType('STREAM_END'));
        self::assertSame('call.channel_end', CelNormalizer::domainType('CHAN_END'));
        self::assertSame('call.dial', CelNormalizer::domainType('APP_START', ['AppName' => 'Dial']));
        self::assertSame('call.prompt', CelNormalizer::domainType('APP_START', ['AppName' => 'Playback']));
        self::assertSame('call.queue', CelNormalizer::domainType('APP_START', ['AppName' => 'Queue']));
        self::assertSame('call.conference', CelNormalizer::domainType('APP_START', ['AppName' => 'ConfBridge']));
        self::assertSame('rrd', CelNormalizer::slugFromConference('conf-rrd-5560'));
        self::assertSame('conf-rrd-5560', CelNormalizer::conferenceFromAppData('conf-rrd-5560,c-rrd-5560-bridge,c-rrd-5560-admin'));
        self::assertSame('call.page', CelNormalizer::domainType('APP_START', ['AppName' => 'Page']));
        self::assertSame('call.busy', CelNormalizer::domainType('APP_START', ['AppName' => 'Busy']));
        self::assertSame('call.voicemail', CelNormalizer::domainType('APP_START', ['AppName' => 'VoiceMail']));
        self::assertNull(CelNormalizer::domainType('APP_START', ['AppName' => 'NoOp']));
        self::assertNull(CelNormalizer::domainType('APP_START', ['AppName' => 'Set']));
        self::assertSame('call.bridged', CelNormalizer::domainType('BRIDGE_ENTER'));
        self::assertSame('call.unbridged', CelNormalizer::domainType('BRIDGE_EXIT'));
        self::assertSame('call.dtmf', CelNormalizer::domainType('DTMF'));
        self::assertSame('call.blind_transfer', CelNormalizer::domainType('BLINDTRANSFER'));
        self::assertSame('call.hold', CelNormalizer::domainType('HOLD'));
        self::assertSame('5', CelNormalizer::parseExtra('5')['digit']);
        self::assertSame('1003', CelNormalizer::parseExtra('{"extension":"1003"}')['transfer_exten']);
        $xfer = CelNormalizer::parseExtra('{"extension":"1006","transferee_channel_linkedid":"orig-a","parking_space":"71"}');
        self::assertSame('orig-a', $xfer['dest_linkedid']);
        self::assertSame('71', $xfer['parking_space']);
    }

    public function testDropsWhenTenantCannotBeResolved(): void
    {
        $n = new CelNormalizer();
        $row = new CelRow(1, 'CHAN_START', 'u1', 'u1', '1001', '1002', 'PJSIP/1001', '', '2026-09-10 12:00:00', []);
        self::assertNull($n->normalize($row));
    }
}
