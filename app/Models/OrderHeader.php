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
            $normalizedStatus = strtolower(trim((string) ($order->courier_status ?? '')));
            if ($order->isDirty('courier_status') && $normalizedStatus === 'delivered') {
                $recipientEmail = trim((string) $order->customer_email);
                if (!empty($recipientEmail) && filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
                    if (EmailLog::hasBeenSent((string) $order->order_number, EmailLog::TYPE_ORDER_DELIVERED_REVIEW)) {
                        return;
                    }

                    if (empty($order->secure_token)) {
                        $order->secure_token = \Illuminate\Support\Str::random(32);
                        $order->saveQuietly();
                    }

                    EmailLog::sendAndLog(
                        EmailLog::TYPE_ORDER_DELIVERED_REVIEW,
                        $recipientEmail,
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
