<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Ops;

use CaptainPbx\CaptainCore\Ops\UnixSystemAgent;
use PHPUnit\Framework\TestCase;

final class SystemAgentClientTest extends TestCase
{
    public function testPingAgainstDryRunAgent(): void
    {
        $agentBin = dirname(__DIR__, 2) . '/bin/captain-system-agent';
        if (!is_file($agentBin) || !is_executable('/usr/bin/python3')) {
            self::markTestSkipped('python3 + captain-system-agent required');
        }
        $socket = sys_get_temp_dir() . '/captain-agent-' . bin2hex(random_bytes(4)) . '.sock';
        $scratch = sys_get_temp_dir() . '/captain-agent-net-' . bin2hex(random_bytes(4));
        mkdir($scratch, 0777, true);
        $cmd = sprintf(
            'CAPTAIN_SYSTEM_AGENT_SOCKET=%s CAPTAIN_AGENT_DRY_RUN=1 CAPTAIN_AGENT_ALLOW_UID=%d '
            . 'CAPTAIN_SYSTEM_DESIRED=%s CAPTAIN_NETWORK_INTERFACES=%s CAPTAIN_NETWORK_RESOLV=%s CAPTAIN_NETWORK_HOSTS=%s '
            . 'CAPTAIN_DHCPCD_CONF=%s CAPTAIN_CERTS_ROOT=%s CAPTAIN_SSL_LIVE=%s CAPTAIN_DATADIR=%s CAPTAIN_ASTERISK_SPOOL=%s '
            . '/usr/bin/python3 %s',
            escapeshellarg($socket),
            posix_geteuid(),
            escapeshellarg($scratch . '/desired'),
            escapeshellarg($scratch . '/interfaces'),
            escapeshellarg($scratch . '/resolv.conf'),
            escapeshellarg($scratch . '/hosts'),
            escapeshellarg($scratch . '/dhcpcd.conf'),
            escapeshellarg($scratch . '/certs'),
            escapeshellarg($scratch . '/ssl'),
            escapeshellarg($scratch),
            escapeshellarg($scratch . '/spool'),
            escapeshellarg($agentBin),
        );
        $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($proc);
        $deadline = microtime(true) + 3.0;
        while (microtime(true) < $deadline && !file_exists($socket)) {
            usleep(50_000);
        }
        try {
            self::assertFileExists($socket);
            $client = new UnixSystemAgent($socket, 3.0);
            self::assertTrue($client->available());
            $pong = $client->call('ping');
            self::assertTrue($pong->ok);
            self::assertSame('pong', $pong->message);
            $bad = $client->call('not.a.verb');
            self::assertFalse($bad->ok);
            self::assertSame('unknown verb', $bad->error);
            $zone = $client->call('timezone.set', ['zone' => 'Asia/Kolkata']);
            self::assertTrue($zone->ok);
            self::assertStringContainsString('Asia/Kolkata', $zone->message);
            $svc = $client->call('service.restart', ['unit' => 'nginx']);
            self::assertTrue($svc->ok);
            self::assertStringContainsString('nginx', $svc->message);
            $badUnit = $client->call('service.stop', ['unit' => 'sshd']);
            self::assertFalse($badUnit->ok);
            self::assertSame('unit not allowlisted', $badUnit->error);
            $status = $client->call('network.status');
            self::assertTrue($status->ok);
            self::assertArrayHasKey('interfaces', $status->data);
            self::assertIsArray($status->data['interfaces'] ?? null);
            $badHost = $client->call('hostname.set', ['name' => 'localhost']);
            self::assertFalse($badHost->ok);
            self::assertSame('invalid hostname', $badHost->error);
            $host = $client->call('hostname.set', ['name' => 'captain-lab']);
            self::assertTrue($host->ok);
            self::assertStringContainsString('captain-lab', $host->message);
            $relay = $client->call('mail.relay', [
                'enabled' => '1',
                'host' => 'smtp.example.com',
                'port' => '587',
                'encryption' => 'starttls',
                'username' => 'user',
                'password' => 'secret',
                'from_address' => 'user@example.com',
            ]);
            self::assertTrue($relay->ok);
            self::assertStringContainsString('mail relay', $relay->message);
            $apt = $client->call('apt.status');
            self::assertTrue($apt->ok);
            self::assertTrue($apt->data['locked'] ?? false);
            self::assertContains('php-fpm', $apt->data['held'] ?? []);
            $needConfirm = $client->call('apt.apply', ['scope' => 'stack']);
            self::assertFalse($needConfirm->ok);
            self::assertSame('stack upgrades are disabled', $needConfirm->error);
            $aptApply = $client->call('apt.apply', ['scope' => 'safe']);
            self::assertTrue($aptApply->ok);
            self::assertStringContainsString('dry-run', $aptApply->message);
            $ensure = $client->call('certs.selfsigned.ensure', [
                'cert_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
                'common_name' => 'captain-lab',
                'sans' => 'captain-lab,localhost,127.0.0.1',
            ]);
            self::assertTrue($ensure->ok);
            self::assertSame('01ARZ3NDEKTSV4RRFFQ69G5FAV', $ensure->data['cert_id'] ?? null);
            $inspect = $client->call('certs.inspect', ['path' => $scratch . '/ssl/captainpbx.crt']);
            self::assertTrue($inspect->ok);
            self::assertArrayHasKey('fingerprint_sha256', $inspect->data);
            $webroot = $client->call('certs.nginx.acme_webroot', []);
            self::assertTrue($webroot->ok);
            self::assertArrayHasKey('webroot', $webroot->data);
            $acmeIssue = $client->call('certs.acme.issue', [
                'cert_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAW',
                'domains' => 'pbx.example.test',
                'email' => 'ops@example.test',
                'provider' => 'letsencrypt',
                'set_default' => '1',
            ]);
            self::assertTrue($acmeIssue->ok);
            self::assertSame('01ARZ3NDEKTSV4RRFFQ69G5FAW', $acmeIssue->data['cert_id'] ?? null);
            self::assertSame('DRYRUN-ACME', $acmeIssue->data['fingerprint_sha256'] ?? null);
            $liveCrt = $scratch . '/ssl/captainpbx.crt';
            $liveKey = $scratch . '/ssl/captainpbx.key';
            self::assertTrue(is_link($liveCrt));
            self::assertTrue(is_link($liveKey));
            self::assertStringContainsString('01ARZ3NDEKTSV4RRFFQ69G5FAW', (string) readlink($liveCrt));
            self::assertStringContainsString('fullchain.pem', (string) readlink($liveCrt));
            self::assertFileDoesNotExist($scratch . '/ssl/captain.crt');
            $customAcme = $client->call('certs.acme.issue', [
                'cert_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAX',
                'domains' => 'corp.example.test',
                'email' => 'ops@example.test',
                'provider' => 'custom',
                'directory' => 'https://acme.example.test/directory',
                'set_default' => '0',
            ]);
            self::assertTrue($customAcme->ok);
            self::assertStringContainsString('acme.example.test', (string) ($customAcme->data['provider_directory'] ?? ''));
            self::assertStringContainsString('01ARZ3NDEKTSV4RRFFQ69G5FAW', (string) readlink($liveCrt));
            self::assertStringNotContainsString('01ARZ3NDEKTSV4RRFFQ69G5FAX', (string) readlink($liveCrt));
            $tenantsRoot = $scratch . '/tenants/01ARZ3NDEKTSV4RRFFQ69G5FAY/prompts/01ARZ3NDEKTSV4RRFFQ69G5FAZ';
            mkdir($tenantsRoot, 0777, true);
            $src = $tenantsRoot . '/upload.wav';
            $dest = $tenantsRoot . '/prompt.wav';
            file_put_contents($src, "RIFF" . pack('V', 36) . "WAVEfmt ");
            $convert = $client->call('media.convert', [
                'src' => $src,
                'dest' => $dest,
                'sample_rate' => '8000',
                'channels' => '1',
            ]);
            self::assertTrue($convert->ok);
            self::assertFileExists($dest);
            $badGreeting = $client->call('voicemail.greeting.publish', [
                'src' => $dest,
                'context' => '../etc',
                'mailbox' => '1001',
                'slot' => 'unavail',
            ]);
            self::assertFalse($badGreeting->ok);
            self::assertSame('invalid context', $badGreeting->error);
            $published = $client->call('voicemail.greeting.publish', [
                'src' => $dest,
                'context' => 'vm-acme',
                'mailbox' => '1001',
                'slot' => 'unavail',
            ]);
            self::assertTrue($published->ok);
            $spoolWav = $scratch . '/spool/voicemail/vm-acme/1001/unavail.wav';
            self::assertFileExists($spoolWav);
            $deleted = $client->call('voicemail.greeting.delete', [
                'context' => 'vm-acme',
                'mailbox' => '1001',
                'slot' => 'unavail',
            ]);
            self::assertTrue($deleted->ok);
            self::assertFileDoesNotExist($spoolWav);
            $badIface = $client->call('network.apply', ['iface' => '../lo', 'method' => 'dhcp']);
            self::assertFalse($badIface->ok);
            self::assertSame('invalid interface', $badIface->error);
            $badStatic = $client->call('network.apply', [
                'iface' => 'eth0',
                'method' => 'static',
                'address' => 'not-an-ip',
            ]);
            self::assertFalse($badStatic->ok);
            $noGw = $client->call('network.apply', [
                'iface' => 'eth0',
                'method' => 'static',
                'address' => '192.168.1.10',
                'prefix' => '24',
                'dns' => '1.1.1.1',
            ]);
            self::assertFalse($noGw->ok);
            self::assertSame('gateway required for static', $noGw->error);
            $applied = $client->call('network.apply', [
                'iface' => 'eth0',
                'method' => 'static',
                'address' => '192.168.1.10',
                'prefix' => '24',
                'gateway' => '192.168.1.1',
                'dns' => '1.1.1.1 8.8.8.8',
                'search' => 'local',
            ]);
            self::assertTrue($applied->ok);
            self::assertStringContainsString('eth0', $applied->message);
            self::assertFileExists($scratch . '/interfaces');
            self::assertStringContainsString('gateway 192.168.1.1', (string) file_get_contents($scratch . '/interfaces'));
            self::assertFileExists($scratch . '/resolv.conf');
            self::assertStringContainsString('nameserver 1.1.1.1', (string) file_get_contents($scratch . '/resolv.conf'));
            self::assertStringContainsString('nameserver 8.8.8.8', (string) file_get_contents($scratch . '/resolv.conf'));
            self::assertFileExists($scratch . '/dhcpcd.conf');
            self::assertStringContainsString('denyinterfaces eth0', (string) file_get_contents($scratch . '/dhcpcd.conf'));
            self::assertStringContainsString('nohook resolv.conf', (string) file_get_contents($scratch . '/dhcpcd.conf'));
            $dhcp = $client->call('network.apply', ['iface' => 'eth0', 'method' => 'dhcp']);
            self::assertTrue($dhcp->ok);
            self::assertStringNotContainsString('denyinterfaces eth0', (string) file_get_contents($scratch . '/dhcpcd.conf'));
            self::assertStringNotContainsString('nohook resolv.conf', (string) file_get_contents($scratch . '/dhcpcd.conf'));
        } finally {
            proc_terminate($proc);
            proc_close($proc);
            @unlink($socket);
            foreach (glob($scratch . '/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($scratch . '/desired');
            @rmdir($scratch);
        }
    }

    public function testMissingSocketIsUnavailable(): void
    {
        $client = new UnixSystemAgent('/tmp/captain-agent-missing.sock');
        self::assertFalse($client->available());
        $result = $client->call('ping');
        self::assertFalse($result->ok);
        self::assertNotNull($result->error);
    }

    public function testFirewallApplyWaitsForNftReload(): void
    {
        self::assertSame(8.0, UnixSystemAgent::timeoutFor('ping'));
        self::assertSame(180.0, UnixSystemAgent::timeoutFor('firewall.apply'));
        self::assertSame(20.0, UnixSystemAgent::timeoutFor('firewall.inspect'));
        self::assertSame(180.0, UnixSystemAgent::timeoutFor('firewall.allow'));
        self::assertSame(45.0, UnixSystemAgent::timeoutFor('fqdn.refresh'));
    }
}
