<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    protected $fillable = [
        'code',
        'bulk_code',
        'discount_type',
        'discount_value',
        'has_min_cart_value',
        'min_cart_value',
        'expiry_date',
        'is_active',
        'is_used',
        'used_at',
        'used_order_number',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'discount_value'     => 'float',
            'has_min_cart_value' => 'boolean',
            'min_cart_value'     => 'float',
            'expiry_date'        => 'date',
            'is_active'          => 'boolean',
            'is_used'            => 'boolean',
            'used_at'            => 'datetime',
        ];
    }

    /**
     * Normalize a user-supplied coupon code.
     */
    public static function normalizeCode(?string $code): string
    {
        return strtoupper(trim((string) $code));
    }

    /**
     * Validate whether this coupon can be redeemed for the given cart subtotal.
     * Returns an error message string if invalid, or null if valid.
     */
    public function validateEligibility(float $cartSubtotal): ?string
    {
        if (!$this->is_active) {
            return 'This coupon code is currently inactive.';
        }

        if ($this->is_used || !empty($this->used_order_number) || !empty($this->used_at)) {
            return 'This coupon code has already been used and can only be redeemed once.';
        }

        if ($this->expiry_date) {
            $expiryEnd = Carbon::parse($this->expiry_date->format('Y-m-d'), 'Asia/Colombo')->endOfDay();
            if ($expiryEnd->lt(now('Asia/Colombo'))) {
                return 'This coupon code has expired.';
            }
        }

        if ($this->has_min_cart_value && (float) $this->min_cart_value > 0) {
            if ($cartSubtotal < (float) $this->min_cart_value) {
                return 'Minimum cart subtotal of Rs. ' . number_format((float) $this->min_cart_value, 2) . ' is required for this coupon.';
            }
        }

        return null;
    }

    /**
     * Calculate discount amount for the given net payable amount before coupon.
     */
    public function calculateDiscount(float $amountBeforeCoupon): float
    {
        $amountBeforeCoupon = max(0.0, $amountBeforeCoupon);
        $value = max(0.0, (float) $this->discount_value);
        $type = strtolower(trim((string) $this->discount_type));

        if (in_array($type, ['percentage', 'percent', '%'], true)) {
            $percent = min($value, 100.0);
            $discount = round($amountBeforeCoupon * ($percent / 100), 2);
        } else {
            $discount = round($value, 2);
        }

        return min($discount, $amountBeforeCoupon);
    }

    /**
     * Human-readable discount label (e.g. "10% OFF" or "Rs. 500.00 OFF").
     */
    public function discountLabel(): string
    {
        $type = strtolower(trim((string) $this->discount_type));
        $val = (float) $this->discount_value;

        if (in_array($type, ['percentage', 'percent', '%'], true)) {
            $formatted = fmod($val, 1.0) === 0.0 ? number_format($val, 0) : number_format($val, 2);
            return $formatted . '% OFF';
        }

        return 'Rs. ' . number_format($val, 2) . ' OFF';
    }
}
