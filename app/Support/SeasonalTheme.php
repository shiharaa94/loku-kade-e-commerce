<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class SeasonalTheme
{
    public const SEASONS = [
        'christmas' => [
            'name'        => 'Christmas Snow',
            'header_glow' => true,
        ],
        'newyear' => [
            'name'        => 'New Year Celebration',
            'header_glow' => false,
        ],
        'valentine' => [
            'name'        => "Valentine's Season",
            'header_glow' => false,
        ],
        'avurudu' => [
            'name'        => 'Sinhala & Tamil New Year',
            'header_glow' => false,
        ],
        'vesak' => [
            'name'        => 'Vesak Lantern Season',
            'header_glow' => false,
        ],
        'blackfriday' => [
            'name'        => 'Black Friday Deals',
            'header_glow' => false,
        ],
    ];

    /**
     * Resolve the active seasonal effect key for the given date (Asia/Colombo) or override.
     */
    public static function resolve(?CarbonInterface $now = null, ?string $override = null): ?string
    {
        if ($override !== null) {
            $normalized = strtolower(trim($override));
            if (in_array($normalized, ['none', 'off', 'false', '0'], true)) {
                return null;
            }
            if (array_key_exists($normalized, self::SEASONS)) {
                return $normalized;
            }
        }

        $configured = strtolower(trim((string) config('services.seasonal_effect', 'auto')));
        if (in_array($configured, ['none', 'off', 'false', '0'], true)) {
            return null;
        }
        if ($configured !== '' && $configured !== 'auto' && array_key_exists($configured, self::SEASONS)) {
            return $configured;
        }

        $date = $now
            ? CarbonImmutable::instance($now)->setTimezone('Asia/Colombo')
            : CarbonImmutable::now('Asia/Colombo');

        $month = (int) $date->month;
        $day = (int) $date->day;

        // Christmas Season: Dec 1 - Dec 27
        if ($month === 12 && $day >= 1 && $day <= 27) {
            return 'christmas';
        }

        // New Year Celebration: Dec 28 - Jan 5
        if (($month === 12 && $day >= 28) || ($month === 1 && $day <= 5)) {
            return 'newyear';
        }

        // Valentine's Season: Feb 8 - Feb 15
        if ($month === 2 && $day >= 8 && $day <= 15) {
            return 'valentine';
        }

        // Sinhala & Tamil New Year (Avurudu): Apr 8 - Apr 18
        if ($month === 4 && $day >= 8 && $day <= 18) {
            return 'avurudu';
        }

        // Vesak Lantern Season: May 15 - May 27
        if ($month === 5 && $day >= 15 && $day <= 27) {
            return 'vesak';
        }

        // Black Friday / Cyber Week: Nov 20 - Nov 30
        if ($month === 11 && $day >= 20 && $day <= 30) {
            return 'blackfriday';
        }

        return null;
    }

    /**
     * Get metadata for a given season key.
     */
    public static function meta(?string $season): ?array
    {
        if (!$season || !array_key_exists($season, self::SEASONS)) {
            return null;
        }

        return self::SEASONS[$season];
    }
}
