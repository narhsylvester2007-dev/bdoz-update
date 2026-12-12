<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Key/value site settings stored in the existing `site_config` table
 * (columns: id, key, value VARCHAR(200)). Used for brand name, theme colours,
 * feature switches and every other admin-editable value.
 */
final class Settings
{
    private static ?array $cache = null;

    public const DEFAULTS = [
        'brand_name' => 'Best Data Offer Zone',
        'brand_short' => 'BDOZ',
        'brand_tagline' => 'Affordable data bundles, delivered fast.',
        'brand_logo_url' => '',
        'brand_primary' => '#2563eb',
        'brand_accent' => '#f59e0b',
        'brand_bg' => '#0b1220',
        'brand_surface' => '#111a2e',
        'brand_text' => '#e5e7eb',
        'support_email' => '',
        'support_phone' => '',
        'support_whatsapp' => '',
    ];

    private static function load(): array
    {
        if (self::$cache === null) {
            self::$cache = [];
            try {
                foreach (DB::all('SELECT `key`, `value` FROM site_config') as $row) {
                    self::$cache[$row['key']] = (string) $row['value'];
                }
            } catch (\Throwable) {
                // Database not initialised yet (installer / first run).
            }
        }
        return self::$cache;
    }

    public static function get(string $key, string $default = ''): string
    {
        $all = self::load();
        if (array_key_exists($key, $all)) {
            return $all[$key];
        }
        return self::DEFAULTS[$key] ?? $default;
    }

    public static function set(string $key, string $value): void
    {
        $value = mb_substr($value, 0, 200);
        $exists = DB::val('SELECT 1 FROM site_config WHERE `key` = ?', [$key]);
        if ($exists) {
            DB::update('site_config', ['value' => $value], '`key` = ?', [$key]);
        } else {
            DB::insert('site_config', ['key' => $key, 'value' => $value]);
        }
        self::$cache = null;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $v = self::get($key, $default ? '1' : '0');
        return in_array(strtolower($v), ['1', 'true', 'yes', 'on'], true);
    }

    public static function color(string $key): string
    {
        $v = self::get($key);
        return preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? $v : (self::DEFAULTS[$key] ?? '#000000');
    }
}
