<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Module\Channel;

use RuntimeException;

/**
 * Ed25519 signatures for channel packages. Private key never ships on appliances.
 */
final class ChannelSigner
{
    public static function generateKeypair(): array
    {
        if (!function_exists('sodium_crypto_sign_keypair')) {
            throw new RuntimeException('ext-sodium is required to sign channel packages');
        }
        $pair = sodium_crypto_sign_keypair();

        return [
            'secret' => sodium_bin2hex(sodium_crypto_sign_secretkey($pair)),
            'public' => sodium_bin2hex(sodium_crypto_sign_publickey($pair)),
        ];
    }

    public static function sign(string $bytes, string $secretHex): string
    {
        if (!function_exists('sodium_crypto_sign_detached')) {
            throw new RuntimeException('ext-sodium is required to sign channel packages');
        }
        $secret = sodium_hex2bin($secretHex);
        if ($secret === false) {
            throw new RuntimeException('Channel signing key is not valid hex');
        }

        return sodium_bin2hex(sodium_crypto_sign_detached($bytes, $secret));
    }

    public static function verify(string $bytes, string $sigHex, string $publicHex): bool
    {
        if (!function_exists('sodium_crypto_sign_verify_detached') || $sigHex === '' || $publicHex === '') {
            return false;
        }
        $sig = sodium_hex2bin($sigHex);
        $public = sodium_hex2bin($publicHex);
        if ($sig === false || $public === false) {
            return false;
        }

        return sodium_crypto_sign_verify_detached($sig, $bytes, $public);
    }

    public static function sha256File(string $path): string
    {
        $hash = hash_file('sha256', $path);
        if (!is_string($hash) || $hash === '') {
            throw new RuntimeException('Unable to hash ' . $path);
        }

        return $hash;
    }
}
