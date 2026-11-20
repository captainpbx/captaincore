<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Firewall;

use CaptainPbx\CaptainCore\Firewall\ListenPorts;
use CaptainPbx\CaptainCore\Media\TenantMediaPaths;
use PHPUnit\Framework\TestCase;

final class ListenPortsTest extends TestCase
{
    private string $root = '';

    private ?string $previous = null;

    protected function setUp(): void
    {
        $this->previous = getenv('CAPTAIN_DATADIR') ?: null;
        $this->root = sys_get_temp_dir() . '/captain-listen-ports-' . getmypid() . '-' . bin2hex(random_bytes(3));
        mkdir($this->root . '/captainshield/desired', 0777, true);
        putenv('CAPTAIN_DATADIR=' . $this->root);
        $_ENV['CAPTAIN_DATADIR'] = $this->root;
    }

    protected function tearDown(): void
    {
        if ($this->previous !== null && $this->previous !== '') {
            putenv('CAPTAIN_DATADIR=' . $this->previous);
            $_ENV['CAPTAIN_DATADIR'] = $this->previous;
        } else {
            putenv('CAPTAIN_DATADIR');
            unset($_ENV['CAPTAIN_DATADIR']);
        }
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($files as $file) {
            $file->isDir() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
        }
        @rmdir($this->root);
    }

    public function testDefaultsWhenFileMissing(): void
    {
        $ports = new ListenPorts(new TenantMediaPaths());
        $cur = $ports->current();
        self::assertSame(22, $cur['ssh']);
        self::assertSame(80, $cur['http']);
        self::assertSame(443, $cur['https']);
        self::assertSame(5060, $cur['sip_udp']);
        self::assertSame(5061, $cur['sip_tls']);
        self::assertSame([], $cur['extra']);
    }

    public function testSaveExtraSipAndAdmin(): void
    {
        $ports = new ListenPorts(new TenantMediaPaths());
        $saved = $ports->save([
            'ssh' => 2222,
            'http' => 80,
            'https' => 443,
            'sip_udp' => 5060,
            'sip_tcp' => 5060,
            'sip_tls' => 5061,
            'extra' => [
                ['label' => 'Provisioning', 'proto' => 'tcp', 'port' => 8443, 'group' => 'admin'],
                ['label' => 'Alt SIP', 'proto' => 'udp', 'port' => 5065, 'group' => 'sip'],
            ],
        ]);
        self::assertSame(2222, $saved['ssh']);
        self::assertCount(2, $saved['extra']);
        self::assertSame(8443, $saved['extra'][0]['port']);
        self::assertSame('service', $saved['extra'][0]['bind']);
        self::assertSame('sip', $saved['extra'][1]['group']);
        $binds = $ports->extraSipBinds();
        self::assertSame([['proto' => 'udp', 'port' => 5065]], $binds);
        $labels = $ports->firewallLabels();
        self::assertContains('tcp/2222 SSH', $labels['admin']);
        self::assertContains('tcp/8443 Provisioning', $labels['admin']);
        self::assertContains('udp/5065 Alt SIP', $labels['sip']);
    }

    public function testRejectsForbiddenAndCollision(): void
    {
        $ports = new ListenPorts(new TenantMediaPaths());
        try {
            $ports->save(['https' => 8088]);
            self::fail('expected forbidden port');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('8088', $e->getMessage());
        }
        try {
            $ports->save([
                'ssh' => 22,
                'http' => 80,
                'https' => 443,
                'sip_udp' => 5060,
                'sip_tcp' => 5060,
                'sip_tls' => 5061,
                'extra' => [['proto' => 'tcp', 'port' => 443, 'group' => 'admin']],
            ]);
            self::fail('expected collision');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('collides', $e->getMessage());
        }
    }

    public function testFirewallOnlyExtraSkipsPjsipBind(): void
    {
        $ports = new ListenPorts(new TenantMediaPaths());
        $saved = $ports->save([
            'ssh' => 22,
            'http' => 80,
            'https' => 443,
            'sip_udp' => 5060,
            'sip_tcp' => 5060,
            'sip_tls' => 5061,
            'extra' => [
                ['label' => 'Custom TCP', 'proto' => 'tcp', 'port' => 9100, 'group' => 'admin', 'bind' => 'none'],
                ['label' => 'Custom SIP port', 'proto' => 'udp', 'port' => 5065, 'group' => 'sip', 'bind' => 'none'],
            ],
        ]);
        self::assertSame('none', $saved['extra'][0]['bind']);
        self::assertSame('none', $saved['extra'][1]['bind']);
        self::assertSame([], $ports->extraSipBinds());
        $labels = $ports->firewallLabels();
        self::assertContains('tcp/9100 Custom TCP', $labels['admin']);
        self::assertContains('udp/5065 Custom SIP port', $labels['sip']);
    }
}
