<?php
declare(strict_types=1);

namespace App\Core;

final class Auth
{
    private static ?array $user = null;
    private static bool $resolved = false;

    public static function user(): ?array
    {
        if (!self::$resolved) {
            self::$resolved = true;
            $id = Session::get('user_id');
            if ($id) {
                $u = DB::one('SELECT * FROM users WHERE id = ?', [(int) $id]);
                if ($u && (int) $u['is_active'] === 1) {
                    self::$user = $u;
                } else {
                    Session::forget('user_id');
                }
            }
        }
        return self::$user;
    }

    public static function id(): ?int
    {
        $u = self::user();
        return $u ? (int) $u['id'] : null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function isAdmin(): bool
    {
        $u = self::user();
        return $u !== null && $u['role'] === 'admin';
    }

    public static function login(array $user): void
    {
        session_regenerate_id(true);
        Session::set('user_id', (int) $user['id']);
        self::$user = $user;
        self::$resolved = true;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        self::$user = null;
        self::$resolved = true;
    }

    /** Verifies a password and transparently upgrades legacy Flask/Werkzeug hashes to bcrypt. */
    public static function verifyPassword(array $user, string $password): bool
    {
        $stored = (string) $user['password_hash'];
        if (!\App\Services\PasswordHasher::verify($password, $stored)) {
            return false;
        }
        if (\App\Services\PasswordHasher::needsRehash($stored)) {
            DB::update('users', ['password_hash' => \App\Services\PasswordHasher::hash($password)], 'id = ?', [(int) $user['id']]);
        }
        return true;
    }
}
