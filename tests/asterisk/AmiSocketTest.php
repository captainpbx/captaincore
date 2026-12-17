<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Asterisk;

use CaptainPbx\CaptainCore\Asterisk\AmiSocket;
use PHPUnit\Framework\TestCase;

final class AmiSocketTest extends TestCase
{
    /** Asterisk sends its greeting as one line. Waiting for a blank line after it cost two seconds per login. */
    public function testConnectDoesNotWaitAfterTheGreeting(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($server);
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($server, false), ':'), 1);
        $code = '$s = stream_socket_server("tcp://127.0.0.1:" . $argv[1]); echo "up\n"; $c = stream_socket_accept($s, 10); fwrite($c, "Asterisk Call Manager/11.0.0\r\n"); fgets($c); fwrite($c, "Response: Success\r\nMessage: Hello\r\n\r\n"); sleep(5);';
        fclose($server);
        $p = proc_open([PHP_BINARY, '-r', $code, '--', (string) $port], [1 => ['pipe', 'w']], $pipes);
        self::assertIsResource($p);
        fgets($pipes[1]);
        try {
            $socket = new AmiSocket('127.0.0.1', $port);
            $t = microtime(true);
            $socket->connect();
            self::assertLessThan(1.0, microtime(true) - $t);
            $socket->send(['Action' => 'Login']);
            $frame = $socket->readFrame(2.0);
            self::assertSame(['Success', 'Hello'], [$frame?->get('Response'), $frame?->get('Message')]);
            $socket->close();
        } finally {
            proc_terminate($p);
            proc_close($p);
        }
    }
}
