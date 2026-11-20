<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Storage;

use Throwable;

/**
 * Write → read-back → delete probe for every ObjectStorage driver.
 */
final class ConnectivityProbe
{
    /**
     * @return array{ok: bool, latency_ms: int, driver: string, key: string, error: ?string}
     */
    public function test(ObjectStorage $storage): array
    {
        $started = hrtime(true);
        $key = '.captain-vault-probe/' . bin2hex(random_bytes(8)) . '.txt';
        $payload = 'captain-vault-probe ' . gmdate('c') . ' ' . bin2hex(random_bytes(4));
        try {
            $storage->put($key, $payload, 'text/plain');
            $back = $storage->get($key);
            if ($back !== $payload) {
                throw new \RuntimeException('Read-back mismatch');
            }
            try {
                $storage->delete($key);
            } catch (Throwable) {
                // best-effort cleanup
            }
            $ms = (int) round((hrtime(true) - $started) / 1e6);

            return [
                'ok' => true,
                'latency_ms' => $ms,
                'driver' => $storage->driverId(),
                'key' => $key,
                'error' => null,
            ];
        } catch (Throwable $e) {
            try {
                $storage->delete($key);
            } catch (Throwable) {
            }
            $ms = (int) round((hrtime(true) - $started) / 1e6);

            return [
                'ok' => false,
                'latency_ms' => $ms,
                'driver' => $storage->driverId(),
                'key' => $key,
                'error' => $e->getMessage(),
            ];
        }
    }
}
