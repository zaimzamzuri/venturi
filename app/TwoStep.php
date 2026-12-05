<?php
// Two-step sign-in: after the password, a 6-digit code from an authenticator app (TOTP, RFC 6238:
// SHA-1, 30 seconds, as every app reads it), or one of ten single-use recovery codes for a lost
// phone. Each person turns it on in Your account; the owner can ask everyone to use it.

declare(strict_types=1);

namespace Venturi;

final class TwoStep
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function enabled(?array $user): bool
    {
        return $user !== null && !empty($user['totp_enabled_at']);
    }

    /** True when the owner asks every team member to use it (Settings › Team). */
    public static function required(): bool
    {
        return Settings::get('two_step_required') === '1';
    }

    /** A new key for an authenticator app: 20 random bytes, as base32 (32 letters and digits). */
    public static function newSecret(): string
    {
        return self::base32(random_bytes(20));
    }

    /** The address the app reads from the QR code. */
    public static function uri(string $secret, string $email): string
    {
        $issuer = 'Venturi ' . (string) preg_replace('/^www\./', '', (string) parse_url(url(), PHP_URL_HOST));
        return 'otpauth://totp/' . rawurlencode(trim($issuer) . ':' . $email) . '?' . http_build_query([
            'secret' => $secret, 'issuer' => trim($issuer), 'algorithm' => 'SHA1', 'digits' => 6, 'period' => 30,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** The 6-digit code for a key at a 30-second step. */
    public static function code(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('N2', 0, $step), self::unbase32($secret), true);
        $o = ord($hash[19]) & 0x0F;
        $n = ((ord($hash[$o]) & 0x7F) << 24) | (ord($hash[$o + 1]) << 16) | (ord($hash[$o + 2]) << 8) | ord($hash[$o + 3]);
        return str_pad((string) ($n % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /**
     * The step a code matches (now, or 30 seconds either side, for a phone's clock a little off), or
     * null. A step at or before $lastStep is refused: each code works once.
     */
    public static function match(string $secret, string $code, ?int $lastStep = null, ?int $now = null): ?int
    {
        $code = (string) preg_replace('/\D/', '', $code);
        if (strlen($code) !== 6 || $secret === '') {
            return null;
        }
        $at = intdiv($now ?? time(), 30);
        foreach ([0, -1, 1] as $d) {
            $step = $at + $d;
            if (($lastStep === null || $step > $lastStep) && hash_equals(self::code($secret, $step), $code)) {
                return $step;
            }
        }
        return null;
    }

    /** Ten new recovery codes ("k7qm-3xpa"): shown once, only their hashes are kept. */
    public static function newRecoveryCodes(int $userId): array
    {
        $codes = [];
        for ($i = 0; $i < 10; $i++) {
            $c = strtolower(self::base32(random_bytes(5)));
            $codes[] = substr($c, 0, 4) . '-' . substr($c, 4, 4);
        }
        Db::update('users', ['recovery_codes' => json_encode(array_map(fn($c) => self::hashCode($c), $codes))], 'id = ?', [$userId]);
        return $codes;
    }

    public static function recoveryLeft(array $user): int
    {
        return count(json_decode((string) ($user['recovery_codes'] ?? ''), true) ?: []);
    }

    /** Turn it on for a person, with the key they proved with a code from their app. */
    public static function enable(int $userId, string $secret, int $step): array
    {
        Db::update('users', ['totp_secret' => Crypto::seal($secret), 'totp_enabled_at' => now(), 'totp_last_step' => $step], 'id = ?', [$userId]);
        return self::newRecoveryCodes($userId);
    }

    public static function disable(int $userId): void
    {
        Db::update('users', ['totp_secret' => null, 'totp_enabled_at' => null, 'totp_last_step' => null, 'recovery_codes' => null], 'id = ?', [$userId]);
    }

    /**
     * A code from the app, or a recovery code (used up), checks out for this person. A code from
     * the app works once, even when two sign-ins send it at the same moment.
     */
    public static function check(array $user, string $code): bool
    {
        $code = strtolower(trim($code));
        $secret = Crypto::open($user['totp_secret'] ?? null);
        if ($code === '' || $secret === '') {
            return false;
        }
        if (preg_match('/^\d{6}$/', (string) preg_replace('/[\s-]/', '', $code))) {
            $step = self::match($secret, $code, isset($user['totp_last_step']) ? (int) $user['totp_last_step'] : null);
            return $step !== null
                && Db::run('UPDATE users SET totp_last_step = ? WHERE id = ? AND (totp_last_step IS NULL OR totp_last_step < ?)', [$step, $user['id'], $step])->rowCount() === 1;
        }
        $hash = self::hashCode($code);
        return Db::tx(function () use ($user, $hash) {
            $left = json_decode((string) Db::value('SELECT recovery_codes FROM users WHERE id = ? FOR UPDATE', [$user['id']]), true) ?: [];
            $at = array_search($hash, $left, true);
            if ($at === false) {
                return false;
            }
            unset($left[$at]);
            Db::update('users', ['recovery_codes' => json_encode(array_values($left))], 'id = ?', [$user['id']]);
            return true;
        });
    }

    public static function base32(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }
        return $out;
    }

    public static function unbase32(string $text): string
    {
        $bits = '';
        foreach (str_split(strtoupper((string) preg_replace('/[^A-Za-z2-7]/', '', $text))) as $c) {
            $bits .= str_pad(decbin(strpos(self::ALPHABET, $c)), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }
        return $out;
    }

    private static function hashCode(string $code): string
    {
        return hash('sha256', (string) preg_replace('/[^a-z0-9]/', '', strtolower($code)));
    }
}
