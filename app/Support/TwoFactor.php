<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Two-factor sign-in with an authenticator app (RFC 6238 TOTP: 6 digits, 30 seconds, SHA-1 — Google
 * Authenticator, Microsoft Authenticator, Authy, 1Password…). CRM §24: required for high-privilege roles
 * (Settings mfa_required_roles, default superadmin, admin, Accountant); anyone may turn it on for themselves.
 *  - A code is accepted for the current step ±1 (clock drift) and never twice (two_factor_last_step).
 *  - 8 recovery codes, shown once, stored only as hashes, each usable once.
 *  - A superadmin can reset someone's two-factor (lost phone); it is in the activity history.
 */
class TwoFactor
{
    public const SESSION = 'two_factor_passed_at';

    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** @return list<string> */
    public static function requiredRoles(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) setting('mfa_required_roles', 'superadmin,admin,Accountant')))));
    }

    public static function enabled(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null && filled($user->two_factor_secret);
    }

    public static function required(User $user): bool
    {
        return self::enabled($user) || (!self::exempt($user) && $user->hasAnyRole(self::requiredRoles()));
    }

    /** Excused by the owner in .env (TWO_FACTOR_EXEMPT_EMAILS); turning two-factor on for the account still counts. */
    public static function exempt(User $user): bool
    {
        return in_array(strtolower($user->email), config('auth.two_factor_exempt_emails', []), true);
    }

    public static function newSecret(): string
    {
        $bytes = random_bytes(20);
        $bits = '';
        foreach (str_split($bytes) as $c) {
            $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn ($chunk) => self::ALPHABET[bindec(str_pad($chunk, 5, '0'))], str_split($bits, 5)));
    }

    private static function decode(string $secret): string
    {
        $bits = '';
        foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $secret))) as $c) {
            $bits .= str_pad(decbin(strpos(self::ALPHABET, $c)), 5, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn ($byte) => chr(bindec($byte)), array_filter(str_split($bits, 8), fn ($b) => strlen($b) === 8)));
    }

    public static function code(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), self::decode($secret), true);
        $offset = ord($hash[19]) & 0x0F;
        $value = ((ord($hash[$offset]) & 0x7F) << 24) | ((ord($hash[$offset + 1]) & 0xFF) << 16) | ((ord($hash[$offset + 2]) & 0xFF) << 8) | (ord($hash[$offset + 3]) & 0xFF);

        return str_pad((string) ($value % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** The matching step, or null. $after: steps at or before it are refused (replay). */
    public static function match(string $secret, string $code, ?int $after = null, ?int $now = null): ?int
    {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) !== 6) {
            return null;
        }
        $current = intdiv($now ?? time(), 30);
        foreach ([0, -1, 1] as $drift) {
            $step = $current + $drift;
            if (($after === null || $step > $after) && hash_equals(self::code($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    public static function secret(User $user): ?string
    {
        return $user->two_factor_secret ? Crypt::decryptString($user->two_factor_secret) : null;
    }

    public static function uri(User $user, string $secret): string
    {
        $issuer = (string) setting('site_name', 'DreamTour');

        return 'otpauth://totp/'.rawurlencode($issuer.':'.$user->email).'?secret='.$secret.'&issuer='.rawurlencode($issuer).'&algorithm=SHA1&digits=6&period=30';
    }

    /** Store a new (unconfirmed) secret; returns it for the setup screen. */
    public static function begin(User $user): string
    {
        $secret = self::newSecret();
        $user->forceFill(['two_factor_secret' => Crypt::encryptString($secret), 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->save();

        return $secret;
    }

    /** Confirm setup with a first code; returns the recovery codes to show once, or null if the code is wrong. */
    public static function confirm(User $user, string $code): ?array
    {
        $secret = self::secret($user);
        $step = $secret ? self::match($secret, $code) : null;
        if ($step === null) {
            return null;
        }
        $codes = self::newRecoveryCodes($user);
        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_last_step' => $step])->save();
        Activity::record('two_factor_enabled', $user);

        return $codes;
    }

    /** Check a sign-in code or a recovery code. */
    public static function verify(User $user, string $input): bool
    {
        $secret = self::secret($user);
        if (!$secret) {
            return false;
        }
        if (($step = self::match($secret, $input, $user->two_factor_last_step)) !== null) {
            $user->forceFill(['two_factor_last_step' => $step])->save();

            return true;
        }
        $hashes = json_decode((string) $user->two_factor_recovery_codes, true) ?: [];
        $hash = hash('sha256', strtolower(trim($input)));
        if (($i = array_search($hash, $hashes, true)) !== false) {
            unset($hashes[$i]);
            $user->forceFill(['two_factor_recovery_codes' => json_encode(array_values($hashes))])->save();
            Activity::record('two_factor_recovery_code_used', $user, ['left' => count($hashes)]);

            return true;
        }

        return false;
    }

    /** @return list<string> */
    public static function newRecoveryCodes(User $user): array
    {
        $codes = array_map(fn () => strtolower(Str::random(4).'-'.Str::random(4)), range(1, 8));
        $user->forceFill(['two_factor_recovery_codes' => json_encode(array_map(fn ($c) => hash('sha256', $c), $codes))])->save();

        return $codes;
    }

    public static function recoveryLeft(User $user): int
    {
        return count(json_decode((string) $user->two_factor_recovery_codes, true) ?: []);
    }

    public static function reset(User $user, User $by): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->save();
        Activity::record('two_factor_reset', $user, ['by' => $by->name]);
    }
}
