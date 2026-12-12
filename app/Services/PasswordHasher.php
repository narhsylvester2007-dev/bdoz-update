<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Verifies password hashes written by the Flask/Werkzeug app so existing users
 * can sign in. Supported: PHP password_hash (bcrypt/argon), Werkzeug
 * "pbkdf2:<digest>:<iters>$salt$hex" and "scrypt:N:r:p$salt$hex".
 * Any legacy hash is rehashed to bcrypt after the first successful login.
 */
final class PasswordHasher
{
    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT);
    }

    public static function verify(string $password, string $stored): bool
    {
        if (str_starts_with($stored, '$2y$') || str_starts_with($stored, '$argon2')) {
            return password_verify($password, $stored);
        }
        if (str_starts_with($stored, 'pbkdf2:')) {
            [$method, $salt, $hash] = array_pad(explode('$', $stored, 3), 3, '');
            $bits = explode(':', $method);
            $digest = $bits[1] ?? 'sha256';
            $iterations = (int) ($bits[2] ?? 260000);
            $calc = hash_pbkdf2($digest, $password, $salt, $iterations, strlen($hash), false);
            return hash_equals($hash, $calc);
        }
        if (str_starts_with($stored, 'scrypt:')) {
            [$method, $salt, $hash] = array_pad(explode('$', $stored, 3), 3, '');
            $bits = explode(':', $method);
            $n = (int) ($bits[1] ?? 32768);
            $r = (int) ($bits[2] ?? 8);
            $p = (int) ($bits[3] ?? 1);
            if ($hash === '' || $salt === '') {
                return false;
            }
            @set_time_limit(180);
            $calc = bin2hex(Scrypt::derive($password, $salt, $n, $r, $p, intdiv(strlen($hash), 2)));
            return hash_equals($hash, $calc);
        }
        return false;
    }

    public static function needsRehash(string $stored): bool
    {
        return !str_starts_with($stored, '$2y$') || password_needs_rehash($stored, PASSWORD_BCRYPT);
    }
}
