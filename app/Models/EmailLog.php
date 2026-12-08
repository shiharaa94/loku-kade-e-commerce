<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailLog extends Model
{
    public const TYPE_ORDER_DISPATCHED = 'order_dispatched';

    public const STATUS_SENDING = 'sending';
    public const STATUS_SENT = 'sent';
    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'order_number',
        'email_type',
        'recipient_email',
        'subject',
        'tracking_number',
        'courier_status',
        'status',
        'attempts',
        'error_message',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    /**
     * Order associated with this email log.
     */
    public function order()
    {
        return $this->belongsTo(OrderHeader::class, 'order_number', 'order_number');
    }
}
