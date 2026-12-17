<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class Configuration extends Model
{
    protected $fillable = [
        'key',
        'value',
    ];

    /**
     * Load web multi-buy discount configuration from the configurations table.
     */
    public static function getWebDiscountConfig(): array
    {
        $defaults = [
            'enabled'    => false,
            'type'       => 'fixed',
            'value'      => 0.0,
            'min_amount' => 0.0,
        ];

        try {
            if (!Schema::hasTable('configurations')) {
                return $defaults;
            }

            $rows = self::whereIn('key', [
                'web_discount_enabled',
                'web_discount_type',
                'web_discount_value',
                'web_discount_min_amount',
                'web_discount',
            ])->pluck('value', 'key');

            $json = [];
            if (!empty($rows['web_discount'])) {
                $decoded = json_decode((string) $rows['web_discount'], true);
                if (is_array($decoded)) {
                    $json = $decoded;
                }
            }

            $rawEnabled = $rows->has('web_discount_enabled')
                ? $rows['web_discount_enabled']
                : ($json['enabled'] ?? false);

            $rawType = $rows->has('web_discount_type')
                ? $rows['web_discount_type']
                : ($json['type'] ?? 'fixed');

            $rawValue = $rows->has('web_discount_value')
                ? $rows['web_discount_value']
                : ($json['value'] ?? 0);

            $rawMin = $rows->has('web_discount_min_amount')
                ? $rows['web_discount_min_amount']
                : ($json['min_amount'] ?? 0);

            return [
                'enabled'    => filter_var($rawEnabled, FILTER_VALIDATE_BOOLEAN),
                'type'       => strtolower(trim((string) ($rawType ?: 'fixed'))),
                'value'      => max(0.0, (float) $rawValue),
                'min_amount' => max(0.0, (float) $rawMin),
            ];
        } catch (\Throwable) {
            return $defaults;
        }
    }

    /**
     * Calculate multi-buy discount based on admin configuration.
     */
    public static function calculateMultiBuyDiscount(float $subtotal, int $totalQty, ?array $config = null): float
    {
        $cfg = $config ?? self::getWebDiscountConfig();

        if (empty($cfg['enabled']) || $totalQty <= 1 || (float) $cfg['value'] <= 0 || $subtotal <= 0) {
            return 0.0;
        }

        if ((float) $cfg['min_amount'] > 0 && $subtotal < (float) $cfg['min_amount']) {
            return 0.0;
        }

        $type = strtolower(trim((string) ($cfg['type'] ?? 'fixed')));
        if (in_array($type, ['percentage', 'percent', '%'], true)) {
            $pct = min((float) $cfg['value'], 100.0);
            return min(round($subtotal * ($pct / 100), 2), $subtotal);
        }

        // Fixed per additional item: (totalQty - 1) * configured value
        return min(round(($totalQty - 1) * (float) $cfg['value'], 2), $subtotal);
    }
}
