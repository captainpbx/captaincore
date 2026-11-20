<?php

declare(strict_types=1);

namespace CaptainPbx\Tests\Security;

use CaptainPbx\CaptainCore\Security\SecretBox;
use PHPUnit\Framework\TestCase;

final class SecretBoxTest extends TestCase
{
    public function testRoundTripWithCurrentPepper(): void
    {
        $box = new SecretBox('test-app-secret-for-unit');
        $enc = $box->encrypt('sip-password-1');
        self::assertTrue($box->isEncrypted($enc));
        self::assertSame('sip-password-1', $box->decrypt($enc));
    }

    public function testDecryptsLegacyPepper(): void
    {
        $appSecret = 'test-app-secret-for-unit';
        $legacyKey = hash('sha256', $appSecret . '|legacy-secret-box', true);
        $nonce = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt('legacy-secret', 'aes-256-gcm', $legacyKey, OPENSSL_RAW_DATA, $nonce, $tag);
        self::assertNotFalse($cipher);
        $payload = SecretBox::PREFIX . base64_encode($nonce . $tag . $cipher);

        $box = new SecretBox($appSecret);
        self::assertSame('legacy-secret', $box->decrypt($payload));
    }
}
