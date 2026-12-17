<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class EmailLog extends Model
{
    public const TYPE_ORDER_PLACED = 'order_placed';
    public const TYPE_ORDER_DISPATCHED = 'order_dispatched';
    public const TYPE_ORDER_DELIVERED_REVIEW = 'order_delivered_review';
    public const TYPE_ORDER_CANCELLED_CUSTOMER = 'order_cancelled_customer';
    public const TYPE_ORDER_DELETED_ADMIN = 'order_deleted_admin';
    public const TYPE_PASSWORD_RESET_OTP = 'password_reset_otp';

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

    /**
     * Send a Mailable synchronously and record its outcome in email_logs.
     */
    public static function sendAndLog(
        string $emailType,
        string $recipientEmail,
        Mailable $mailable,
        ?string $orderNumber = null,
        ?string $subject = null,
        ?string $trackingNumber = null,
        ?string $courierStatus = null
    ): bool {
        $resolvedSubject = $subject;
        if ($resolvedSubject === null && method_exists($mailable, 'envelope')) {
            try {
                $resolvedSubject = $mailable->envelope()->subject;
            } catch (\Throwable) {
                $resolvedSubject = null;
            }
        }

        $log = null;
        try {
            if (Schema::hasTable('email_logs')) {
                if ($orderNumber !== null) {
                    $existing = self::where('order_number', $orderNumber)
                        ->where('email_type', $emailType)
                        ->first();

                    if ($existing) {
                        $existing->update([
                            'recipient_email' => $recipientEmail,
                            'subject'         => $resolvedSubject,
                            'tracking_number' => $trackingNumber,
                            'courier_status'  => $courierStatus,
                            'status'          => self::STATUS_SENDING,
                            'attempts'        => $existing->attempts + 1,
                            'error_message'   => null,
                        ]);
                        $log = $existing;
                    } else {
                        $log = self::create([
                            'order_number'    => $orderNumber,
                            'email_type'      => $emailType,
                            'recipient_email' => $recipientEmail,
                            'subject'         => $resolvedSubject,
                            'tracking_number' => $trackingNumber,
                            'courier_status'  => $courierStatus,
                            'status'          => self::STATUS_SENDING,
                            'attempts'        => 1,
                        ]);
                    }
                } else {
                    $log = self::create([
                        'order_number'    => null,
                        'email_type'      => $emailType,
                        'recipient_email' => $recipientEmail,
                        'subject'         => $resolvedSubject,
                        'tracking_number' => $trackingNumber,
                        'courier_status'  => $courierStatus,
                        'status'          => self::STATUS_SENDING,
                        'attempts'        => 1,
                    ]);
                }
            }
        } catch (\Throwable $logEx) {
            Log::warning("Unable to initialize email_logs record ({$emailType}): " . $logEx->getMessage());
        }

        try {
            Mail::to($recipientEmail)->send($mailable);

            if ($log) {
                try {
                    $log->update([
                        'status'        => self::STATUS_SENT,
                        'sent_at'       => now(),
                        'error_message' => null,
                    ]);
                } catch (\Throwable $updateEx) {
                    Log::warning("Unable to mark email_logs record sent ({$emailType}): " . $updateEx->getMessage());
                }
            }

            return true;
        } catch (\Throwable $mailEx) {
            Log::error("Failed to send {$emailType} email to {$recipientEmail}" . ($orderNumber ? " for order {$orderNumber}" : '') . ': ' . $mailEx->getMessage());

            if ($log) {
                try {
                    $log->update([
                        'status'        => self::STATUS_FAILED,
                        'error_message' => Str::limit($mailEx->getMessage(), 2000),
                    ]);
                } catch (\Throwable $updateEx) {
                    Log::warning("Unable to mark email_logs record failed ({$emailType}): " . $updateEx->getMessage());
                }
            }

            return false;
        }
    }
}
