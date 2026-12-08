<?php

namespace App\Console\Commands;

use App\Mail\OrderDispatchedMail;
use App\Models\EmailLog;
use App\Models\OrderHeader;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class SendOrderDispatchEmails extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'orders:send-dispatch-emails
                            {--days=14 : Look back window in days for recently dispatched orders}
                            {--all : Check all platform orders regardless of age}';

    /**
     * The console command description.
     */
    protected $description = 'Check dispatched platform orders and send a one-time email update to customers with DB email logging';

    /**
     * Normalized courier_status values considered dispatched/in-transit.
     */
    private const DISPATCHED_STATUSES = [
        'dispatched',
        'shipped',
        'in_transit',
        'in transit',
        'out_for_delivery',
        'out for delivery',
        'picked_up',
        'picked up',
        'handed_over',
        'handed over',
    ];

    /**
     * Normalized courier_status values that must never trigger a dispatch email.
     */
    private const EXCLUDED_STATUSES = [
        'delivered',
        'return',
        'returned',
        'return collected',
        'canceled',
        'cancelled',
        'failed',
        'deleted',
    ];

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $ignoreAge = (bool) $this->option('all');
        $cutoffDateTime = now()->subDays($days);
        $cutoffDate = $cutoffDateTime->toDateString();

        $query = OrderHeader::query()
            ->where('order_number', 'like', 'ORD-W-%')
            ->whereNotNull('customer_email')
            ->where('customer_email', '!=', '')
            ->whereNotExists(function ($subQuery) {
                $subQuery->selectRaw('1')
                    ->from('email_logs')
                    ->whereColumn('email_logs.order_number', 'order_headers.order_number')
                    ->where('email_logs.email_type', EmailLog::TYPE_ORDER_DISPATCHED)
                    ->where('email_logs.status', EmailLog::STATUS_SENT);
            })
            ->where(function ($statusQuery) {
                $statusQuery->whereIn(DB::raw("LOWER(TRIM(COALESCE(courier_status, '')))"), self::DISPATCHED_STATUSES)
                    ->orWhere(function ($dateQuery) {
                        $dateQuery->whereNotNull('dispatch_date')
                            ->where('dispatch_date', '!=', '');
                    });
            })
            ->whereRaw("LOWER(TRIM(COALESCE(courier_status, ''))) NOT IN (" . $this->quotedList(self::EXCLUDED_STATUSES) . ')');

        if (!$ignoreAge) {
            $query->where(function ($ageQuery) use ($cutoffDate, $cutoffDateTime) {
                $ageQuery->where(function ($q) use ($cutoffDate) {
                    $q->whereNotNull('dispatch_date')
                        ->where('dispatch_date', '!=', '')
                        ->where('dispatch_date', '>=', $cutoffDate);
                })
                ->orWhere('status_updated_at', '>=', $cutoffDateTime)
                ->orWhere('updated_at', '>=', $cutoffDateTime)
                ->orWhere(function ($q) use ($cutoffDateTime) {
                    $q->where(function ($dq) {
                        $dq->whereNull('dispatch_date')
                            ->orWhere('dispatch_date', '=', '');
                    })
                    ->whereNull('status_updated_at')
                    ->where('created_at', '>=', $cutoffDateTime);
                });
            });
        }

        $sentCount = 0;
        $failedCount = 0;
        $skippedCount = 0;

        $query->orderBy('id')->chunkById(100, function ($orders) use (&$sentCount, &$failedCount, &$skippedCount) {
            foreach ($orders as $order) {
                if (!$this->isOrderEligibleForDispatchEmail($order)) {
                    $skippedCount++;
                    continue;
                }

                $recipientEmail = trim((string) $order->customer_email);
                $subject = OrderDispatchedMail::formatSubject($order->order_number);

                $emailLog = $this->claimEmailLogSlot($order, $recipientEmail, $subject);
                if (!$emailLog) {
                    $skippedCount++;
                    continue;
                }

                try {
                    if (empty($order->secure_token)) {
                        $order->secure_token = Str::random(32);
                        $order->saveQuietly();
                    }

                    $order->loadMissing('details');

                    Mail::to($recipientEmail)->send(new OrderDispatchedMail($order));

                    $emailLog->update([
                        'status'         => EmailLog::STATUS_SENT,
                        'sent_at'        => now(),
                        'error_message'  => null,
                        'tracking_number'=> $order->tracking_number,
                        'courier_status' => $order->courier_status,
                    ]);

                    $sentCount++;
                    $this->info("Dispatch email sent for order {$order->order_number} to {$recipientEmail}.");
                } catch (\Throwable $e) {
                    $emailLog->update([
                        'status'        => EmailLog::STATUS_FAILED,
                        'error_message' => Str::limit($e->getMessage(), 2000),
                    ]);

                    $failedCount++;
                    Log::error("Failed to send dispatch email for order {$order->order_number}: " . $e->getMessage());
                    $this->error("Failed to send dispatch email for order {$order->order_number}: {$e->getMessage()}");
                }
            }
        });

        $this->info("Dispatch check completed. Sent: {$sentCount}, Failed: {$failedCount}, Skipped: {$skippedCount}.");

        return $failedCount > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Validate order origin, status, and customer email before attempting delivery.
     */
    private function isOrderEligibleForDispatchEmail(OrderHeader $order): bool
    {
        if (!str_starts_with((string) $order->order_number, 'ORD-W-')) {
            return false;
        }

        $email = trim((string) $order->customer_email);
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $normalizedStatus = strtolower(trim((string) ($order->courier_status ?? '')));
        if (in_array($normalizedStatus, self::EXCLUDED_STATUSES, true)) {
            return false;
        }

        $hasDispatchedStatus = in_array($normalizedStatus, self::DISPATCHED_STATUSES, true);
        $hasDispatchDate = !empty(trim((string) ($order->dispatch_date ?? '')));

        return $hasDispatchedStatus || $hasDispatchDate;
    }

    /**
     * Atomically claim the email log row so each order only ever sends one dispatch email.
     */
    private function claimEmailLogSlot(OrderHeader $order, string $recipientEmail, string $subject): ?EmailLog
    {
        $existing = EmailLog::where('order_number', $order->order_number)
            ->where('email_type', EmailLog::TYPE_ORDER_DISPATCHED)
            ->first();

        if (!$existing) {
            try {
                return EmailLog::create([
                    'order_number'    => $order->order_number,
                    'email_type'      => EmailLog::TYPE_ORDER_DISPATCHED,
                    'recipient_email' => $recipientEmail,
                    'subject'         => $subject,
                    'tracking_number' => $order->tracking_number,
                    'courier_status'  => $order->courier_status,
                    'status'          => EmailLog::STATUS_SENDING,
                    'attempts'        => 1,
                ]);
            } catch (QueryException $e) {
                return null;
            }
        }

        if ($existing->status === EmailLog::STATUS_SENT) {
            return null;
        }

        if (
            $existing->status === EmailLog::STATUS_SENDING
            && $existing->updated_at
            && $existing->updated_at->gt(now()->subMinutes(30))
        ) {
            return null;
        }

        $claimed = EmailLog::where('id', $existing->id)
            ->where('status', $existing->status)
            ->update([
                'recipient_email' => $recipientEmail,
                'subject'         => $subject,
                'tracking_number' => $order->tracking_number,
                'courier_status'  => $order->courier_status,
                'status'          => EmailLog::STATUS_SENDING,
                'attempts'        => $existing->attempts + 1,
                'error_message'   => null,
                'updated_at'      => now(),
            ]);

        if ($claimed !== 1) {
            return null;
        }

        return $existing->fresh();
    }

    /**
     * Quote string literals for raw SQL IN(...) clauses safely from internal constants.
     */
    private function quotedList(array $values): string
    {
        return implode(', ', array_map(
            fn (string $value) => "'" . str_replace("'", "''", $value) . "'",
            $values
        ));
    }
}
