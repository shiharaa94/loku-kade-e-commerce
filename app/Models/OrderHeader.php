<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderHeader extends Model
{
    protected $fillable = [
        'dispatch_date',
        'order_number',
        'tracking_number',
        'total_amount',
        'discount',
        'agent_id',
        'courier_status',
        'payment_type',
        'shipping_type',
        'shipping_cost',
        'customer_name',
        'customer_email',
        'customer_address',
        'customer_city',
        'customer_pri_mobile',
        'customer_sec_mobile',
        'notify',
        'commission',
        'status_type',
        'status_updated_at',
        'secure_token',
        'receipt_number',
        'receipt_image',
        'fulfillment_type',
    ];

    protected static function booted()
    {
        static::creating(function ($order) {
            if (empty($order->secure_token)) {
                $order->secure_token = \Illuminate\Support\Str::random(32);
            }
        });

        static::updated(function ($order) {
            if ($order->isDirty('courier_status') && strtolower($order->courier_status) === 'delivered') {
                if ($order->customer_email && filter_var($order->customer_email, FILTER_VALIDATE_EMAIL)) {
                    EmailLog::sendAndLog(
                        EmailLog::TYPE_ORDER_DELIVERED_REVIEW,
                        $order->customer_email,
                        new \App\Mail\OrderDeliveredReviewMail($order),
                        $order->order_number,
                        null,
                        $order->tracking_number,
                        $order->courier_status
                    );
                }
            }
        });
    }

    public function agent()
    {
        return $this->belongsTo(User::class, 'agent_id');
    }

    public function details()
    {
        return $this->hasMany(OrderDetails::class, 'order_number', 'order_number');
    }

    public function emailLogs()
    {
        return $this->hasMany(EmailLog::class, 'order_number', 'order_number');
    }

    public function coupon()
    {
        return $this->hasOne(Coupon::class, 'used_order_number', 'order_number');
    }
}
