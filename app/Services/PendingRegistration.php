<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Holds a half-finished registration until its owner proves control of the
 * email address with a one-time code.
 *
 * Nothing touches the database until the code is confirmed, so accounts that
 * were never verified cannot exist. The payload stores only the password
 * hash — the plaintext is never needed after validation.
 */
class PendingRegistration
{
    /** Seconds a pending registration stays confirmable. */
    private const TTL_SECONDS = 600;

    /** Wrong codes allowed before the pending entry is destroyed. */
    private const MAX_ATTEMPTS = 5;

    /**
     * Create (or overwrite) the pending registration and return the code to
     * email. The cache entry and the mailed code are the only copies.
     */
    public static function start(string $name, string $email, string $passwordHash): string
    {
        $code = self::generateCode();

        Cache::put(
            self::cacheKey($email),
            self::payload($name, $email, $passwordHash, $code),
            self::TTL_SECONDS,
        );

        return $code;
    }

    /**
     * Replace the code on an existing pending registration (resend), keeping
     * its expiry and accumulated failed attempts.
     */
    public static function regenerate(string $email): ?string
    {
        $pending = self::pull($email);

        if ($pending === null) {
            return null;
        }

        $code = self::generateCode();
        $pending['code'] = Hash::make($code);

        $remaining = max(1, $pending['expires_at'] - now()->getTimestamp());
        Cache::put(self::cacheKey($email), $pending, $remaining);

        return $code;
    }

    /**
     * @return array{name: string, email: string, password: string, code: string, attempts: int, expires_at: int}|null
     */
    public static function pull(string $email): ?array
    {
        return Cache::get(self::cacheKey($email));
    }

    public static function codeMatches(array $pending, string $code): bool
    {
        return Hash::check($code, $pending['code']);
    }

    /**
     * Register a wrong code. Returns the attempts that remain before the
     * pending registration is destroyed; zero means it is gone.
     */
    public static function recordFailedAttempt(string $email): int
    {
        $pending = self::pull($email);

        if ($pending === null) {
            return 0;
        }

        $pending['attempts'] += 1;
        $remaining = max(1, $pending['expires_at'] - now()->getTimestamp());

        if ($pending['attempts'] >= self::MAX_ATTEMPTS) {
            Cache::forget(self::cacheKey($email));

            return 0;
        }

        Cache::put(self::cacheKey($email), $pending, $remaining);

        return self::MAX_ATTEMPTS - $pending['attempts'];
    }

    public static function forget(string $email): void
    {
        Cache::forget(self::cacheKey($email));
    }

    /**
     * Throttle key for resending: holds for 60 seconds after each mail.
     */
    public static function throttleKey(string $email): string
    {
        return 'register:otp:throttle:'.hash('sha256', Str::lower($email));
    }

    private static function generateCode(): string
    {
        return (string) random_int(100000, 999999);
    }

    /**
     * @return array{name: string, email: string, password: string, code: string, attempts: int, expires_at: int}
     */
    private static function payload(string $name, string $email, string $passwordHash, string $code): array
    {
        return [
            'name' => $name,
            'email' => $email,
            'password' => $passwordHash,
            'code' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => now()->addSeconds(self::TTL_SECONDS)->getTimestamp(),
        ];
    }

    private static function cacheKey(string $email): string
    {
        return 'register:otp:'.hash('sha256', Str::lower($email));
    }
}
