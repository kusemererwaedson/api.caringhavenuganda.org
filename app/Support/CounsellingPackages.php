<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Counselling packages live in the settings table as a JSON list so admins can
 * edit them without a migration. Every read is normalised so older rows and
 * hand-edited values stay safe.
 */
class CounsellingPackages
{
    public const KEY = 'counselling_packages';

    /** Every package, including the ones hidden from members. */
    public static function all(): array
    {
        $packages = json_decode((string) DB::table('settings')->where('key', self::KEY)->value('value'), true);
        if (! is_array($packages)) {
            $packages = config('haven.counselling.packages', []);
        }

        return array_values(array_map(
            fn ($package) => self::normalize($package),
            array_filter($packages, fn ($package) => is_array($package) && ! empty($package['name']))
        ));
    }

    /** The packages members may choose. */
    public static function active(): array
    {
        return array_values(array_filter(self::all(), fn ($package) => $package['active']));
    }

    public static function find(?string $name): ?array
    {
        foreach (self::all() as $package) {
            if ($package['name'] === $name) {
                return $package;
            }
        }

        return null;
    }

    public static function save(array $packages): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => self::KEY],
            ['value' => json_encode(array_values($packages), JSON_UNESCAPED_UNICODE)]
        );
    }

    /**
     * Prices are null until an admin sets them, which members see as
     * "price on request". A price of 0 means the package is free.
     */
    public static function normalize(array $package): array
    {
        return [
            'name' => trim((string) $package['name']),
            'sessions' => max(1, (int) ($package['sessions'] ?? 1)),
            'minutes' => self::number($package['minutes'] ?? null, 5, 600),
            'price_ugx' => self::number($package['price_ugx'] ?? null, 0, 100000000),
            'compare_at_ugx' => self::number($package['compare_at_ugx'] ?? null, 1, 100000000),
            'description' => trim((string) ($package['description'] ?? '')),
            'active' => array_key_exists('active', $package) ? (bool) $package['active'] : true,
        ];
    }

    private static function number(mixed $value, int $min, int $max): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return max($min, min($max, (int) $value));
    }
}
