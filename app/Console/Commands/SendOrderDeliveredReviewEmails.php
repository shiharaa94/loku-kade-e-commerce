<?php

namespace App\Console\Commands;

use App\Mail\OrderDeliveredReviewMail;
use App\Models\EmailLog;
use App\Models\OrderHeader;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class SendOrderDeliveredReviewEmails extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'orders:send-delivered-review-emails
                            {--days=14 : Look back window in days for recently delivered orders}
                            {--all : Check all platform orders regardless of age}';

    /**
     * The console command description.
     */
    protected $description = 'Check delivered platform orders and send a one-time review invitation email with DB email logging';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $ignoreAge = (bool) $this->option('all');
        $cutoffDateTime = now()->subDays($days);

        $query = OrderHeader::query()
            ->where('order_number', 'like', 'ORD-W-%')
            ->whereNotNull('customer_email')
            ->where('customer_email', '!=', '')
            ->whereRaw("LOWER(TRIM(COALESCE(courier_status, ''))) = 'delivered'")
            ->whereNotExists(function ($subQuery) {
                $subQuery->selectRaw('1')
                    ->from('email_logs')
                    ->whereColumn('email_logs.order_number', 'order_headers.order_number')
                    ->where('email_logs.email_type', EmailLog::TYPE_ORDER_DELIVERED_REVIEW)
                    ->where('email_logs.status', EmailLog::STATUS_SENT);
            });

        if (!$ignoreAge) {
            $query->where(function ($ageQuery) use ($cutoffDateTime) {
                $ageQuery->where('status_updated_at', '>=', $cutoffDateTime)
                    ->orWhere('updated_at', '>=', $cutoffDateTime)
                    ->orWhere(function ($q) use ($cutoffDateTime) {
                        $q->whereNull('status_updated_at')
                            ->where('created_at', '>=', $cutoffDateTime);
                    });
            });
        }

        $sentCount = 0;
        $failedCount = 0;
        $skippedCount = 0;

        $query->orderBy('id')->chunkById(100, function ($orders) use (&$sentCount, &$failedCount, &$skippedCount) {
            foreach ($orders as $order) {
                if (!$this->isOrderEligibleForDeliveredEmail($order)) {
                    $skippedCount++;
                    continue;
                }

                $recipientEmail = trim((string) $order->customer_email);
                $subject = OrderDeliveredReviewMail::formatSubject($order->order_number);

                $emailLog = EmailLog::claimOneTimeSlot(
                    $order,
                    EmailLog::TYPE_ORDER_DELIVERED_REVIEW,
                    $recipientEmail,
                    $subject
                );

                if (!$emailLog) {
                    $skippedCount++;
                    continue;
                }

                try {
                    if (empty($order->secure_token)) {
                        $order->secure_token = Str::random(32);
                        $order->saveQuietly();
                    }

                    Mail::to($recipientEmail)->send(new OrderDeliveredReviewMail($order));

                    $emailLog->update([
                        'status'          => EmailLog::STATUS_SENT,
                        'sent_at'         => now(),
                        'error_message'   => null,
                        'tracking_number' => $order->tracking_number,
                        'courier_status'  => $order->courier_status,
                    ]);

                    $sentCount++;
                    $this->info("Delivered review email sent for order {$order->order_number} to {$recipientEmail}.");
                } catch (\Throwable $e) {
                    $emailLog->update([
                        'status'        => EmailLog::STATUS_FAILED,
                        'error_message' => Str::limit($e->getMessage(), 2000),
                    ]);

                    $failedCount++;
                    Log::error("Failed to send delivered review email for order {$order->order_number}: " . $e->getMessage());
                    $this->error("Failed to send delivered review email for order {$order->order_number}: {$e->getMessage()}");
                }
            }
        });

        $this->info("Delivered review check completed. Sent: {$sentCount}, Failed: {$failedCount}, Skipped: {$skippedCount}.");

        return $failedCount > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Validate order origin, delivered status, and customer email before sending review invite.
     */
    private function isOrderEligibleForDeliveredEmail(OrderHeader $order): bool
    {
        if (!str_starts_with((string) $order->order_number, 'ORD-W-')) {
            return false;
        }

        $email = trim((string) $order->customer_email);
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $normalizedStatus = strtolower(trim((string) ($order->courier_status ?? '')));

        return $normalizedStatus === 'delivered';
    }
}
