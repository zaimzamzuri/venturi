<?php
// Secrets at rest (payment keys, saved payment methods, webhook secrets) are sealed with the install's
// APP_KEY from config.php (libsodium secretbox). A copied database is useless without config.php.

declare(strict_types=1);

namespace Venturi;

final class Crypto
{
    private const PREFIX = 'enc:v1:';

    public static function seal(string $plain): string
    {
        if ($plain === '') {
            return '';
        }
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return self::PREFIX . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, self::key()));
    }

    public static function open(?string $sealed): string
    {
        if ($sealed === null || $sealed === '') {
            return '';
        }
        if (!str_starts_with($sealed, self::PREFIX)) {
            return $sealed; // saved before sealing existed, or plain on purpose
        }
        $raw = base64_decode(substr($sealed, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return '';
        }
        $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), self::key());
        return $plain === false ? '' : $plain;
    }

    public static function isSealed(?string $value): bool
    {
        return is_string($value) && str_starts_with($value, self::PREFIX);
    }

    /** A keyed hash (for API keys and visitor ids): same input, same output, useless without APP_KEY. */
    public static function hash(string $value, string $purpose = 'general'): string
    {
        return hash_hmac('sha256', $purpose . "\0" . $value, self::key());
    }

    private static function key(): string
    {
        static $key = null;
        if ($key === null) {
            $raw = base64_decode((string) APP_KEY, true);
            if ($raw === false || strlen($raw) < 32) {
                throw new \RuntimeException('APP_KEY in config.php must be 32 random bytes, base64-encoded.');
            }
            $key = substr(hash('sha256', $raw, true), 0, SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
        }
        return $key;
    }
}
