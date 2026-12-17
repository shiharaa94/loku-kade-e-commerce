<?php

namespace Tests\Feature;

use App\Mail\OrderDeliveredReviewMail;
use App\Models\EmailLog;
use App\Models\OrderDetails;
use App\Models\OrderHeader;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SendOrderDeliveredReviewEmailsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('email_logs');
        Schema::dropIfExists('order_details');
        Schema::dropIfExists('order_headers');

        Schema::create('order_headers', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 64)->unique();
            $table->string('secure_token', 64)->nullable()->unique();
            $table->string('tracking_number', 100)->nullable();
            $table->string('dispatch_date', 50)->nullable();
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->unsignedBigInteger('agent_id')->default(1);
            $table->string('courier_status', 100)->nullable();
            $table->string('payment_type', 50)->nullable();
            $table->string('shipping_type', 50)->nullable();
            $table->decimal('shipping_cost', 10, 2)->default(0);
            $table->string('customer_name')->nullable();
            $table->string('customer_email')->nullable();
            $table->string('customer_address')->nullable();
            $table->string('customer_city')->nullable();
            $table->string('customer_pri_mobile', 30)->nullable();
            $table->string('customer_sec_mobile', 30)->nullable();
            $table->tinyInteger('notify')->default(0);
            $table->tinyInteger('upload')->default(0);
            $table->decimal('commission', 10, 2)->default(0);
            $table->string('status_type', 50)->nullable();
            $table->timestamp('status_updated_at')->nullable();
            $table->string('receipt_number', 100)->nullable();
            $table->string('receipt_image')->nullable();
            $table->string('fulfillment_type', 50)->nullable();
            $table->timestamps();
        });

        $migration = require database_path('migrations/2026_12_08_000001_create_email_logs_table.php');
        $migration->up();

        Schema::create('order_details', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 64)->index();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('stock_id')->nullable();
            $table->string('product_name')->nullable();
            $table->decimal('cost_price', 10, 2)->default(0);
            $table->decimal('selling_price', 10, 2)->default(0);
            $table->integer('quantity')->default(1);
            $table->decimal('amount', 12, 2)->default(0);
            $table->unsignedBigInteger('agent_id')->default(1);
            $table->tinyInteger('exchange')->default(0);
            $table->string('exchange_reason')->nullable();
            $table->timestamps();
        });
    }

    public function test_it_sends_delivered_review_email_once_even_when_updated_via_raw_db_and_never_duplicates(): void
    {
        Mail::fake();

        // Simulate external admin/courier backend inserting/updating order as Delivered via raw DB
        DB::table('order_headers')->insert([
            'order_number'      => 'ORD-W-0201',
            'tracking_number'   => 'D14889999',
            'courier_status'    => 'Delivered',
            'total_amount'      => 2710.00,
            'customer_name'     => 'Kasun Perera',
            'customer_email'    => 'kasun@example.com',
            'status_updated_at' => now(),
            'created_at'        => now(),
            'updated_at'        => now(),
        ]);

        DB::table('order_details')->insert([
            'order_number'  => 'ORD-W-0201',
            'product_name'  => 'Vintage T9 Hair Trimmer',
            'selling_price' => 1480.00,
            'quantity'      => 2,
            'amount'        => 2960.00,
            'agent_id'      => 1,
            'created_at'    => now(),
            'updated_at'    => now(),
        ]);

        // First run sends the email, generates secure_token if missing, and logs it
        $this->artisan('orders:send-delivered-review-emails')->assertExitCode(0);

        Mail::assertSent(OrderDeliveredReviewMail::class, 1);
        Mail::assertSent(OrderDeliveredReviewMail::class, function (OrderDeliveredReviewMail $mail) {
            $rendered = $mail->render();
            $this->assertStringContainsString('ORD-W-0201', $rendered);
            $this->assertStringContainsString('Vintage T9 Hair Trimmer', $rendered);
            $this->assertStringContainsString('Submit Product Reviews', $rendered);
            $this->assertStringContainsString('ඇණවුම සාර්ථකව ඔබ වෙත ලැබී ඇත', $rendered);

            return $mail->hasTo('kasun@example.com')
                && $mail->order->order_number === 'ORD-W-0201'
                && !empty($mail->order->secure_token);
        });

        $this->assertDatabaseHas('email_logs', [
            'order_number'    => 'ORD-W-0201',
            'email_type'      => EmailLog::TYPE_ORDER_DELIVERED_REVIEW,
            'recipient_email' => 'kasun@example.com',
            'courier_status'  => 'Delivered',
            'status'          => EmailLog::STATUS_SENT,
            'attempts'        => 1,
        ]);

        // Second cron run must NOT send again
        $this->artisan('orders:send-delivered-review-emails')->assertExitCode(0);
        Mail::assertSent(OrderDeliveredReviewMail::class, 1);

        // Eloquent updated event afterwards must ALSO not duplicate-send
        $order = OrderHeader::where('order_number', 'ORD-W-0201')->first();
        $order->courier_status = 'Pending';
        $order->save();
        $order->courier_status = 'Delivered';
        $order->save();

        Mail::assertSent(OrderDeliveredReviewMail::class, 1);
        $this->assertSame(1, EmailLog::where('order_number', 'ORD-W-0201')->where('email_type', EmailLog::TYPE_ORDER_DELIVERED_REVIEW)->count());
    }

    public function test_it_skips_non_platform_dispatched_returned_and_empty_email_orders(): void
    {
        Mail::fake();

        OrderHeader::create([
            'order_number'   => 'ORD-5-0001',
            'courier_status' => 'Delivered',
            'customer_name'  => 'Agent Order',
            'customer_email' => 'agent@example.com',
        ]);

        OrderHeader::create([
            'order_number'   => 'ORD-W-0202',
            'courier_status' => 'Dispatched',
            'customer_name'  => 'In Transit Order',
            'customer_email' => 'transit@example.com',
        ]);

        OrderHeader::create([
            'order_number'   => 'ORD-W-0203',
            'courier_status' => 'Delivered / Returned',
            'customer_name'  => 'Returned Order',
            'customer_email' => 'returned@example.com',
        ]);

        OrderHeader::create([
            'order_number'   => 'ORD-W-0204',
            'courier_status' => 'Delivered',
            'customer_name'  => 'No Email Order',
            'customer_email' => '',
        ]);

        $this->artisan('orders:send-delivered-review-emails')->assertExitCode(0);

        Mail::assertNothingSent();
        $this->assertSame(0, EmailLog::count());
    }

    public function test_it_logs_failed_send_and_retries_without_duplicate_log_rows(): void
    {
        DB::table('order_headers')->insert([
            'order_number'   => 'ORD-W-0205',
            'courier_status' => 'Delivered',
            'customer_name'  => 'Nimali Silva',
            'customer_email' => 'nimali@example.com',
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);

        Mail::extend('failing', function () {
            throw new \RuntimeException('SMTP timed out');
        });
        config([
            'mail.mailers.failing' => ['transport' => 'failing'],
            'mail.default'         => 'failing',
        ]);

        $this->artisan('orders:send-delivered-review-emails')->assertExitCode(1);

        $this->assertDatabaseHas('email_logs', [
            'order_number'  => 'ORD-W-0205',
            'email_type'    => EmailLog::TYPE_ORDER_DELIVERED_REVIEW,
            'status'        => EmailLog::STATUS_FAILED,
            'attempts'      => 1,
            'error_message' => 'SMTP timed out',
        ]);

        Mail::fake();
        $this->artisan('orders:send-delivered-review-emails')->assertExitCode(0);

        Mail::assertSent(OrderDeliveredReviewMail::class, 1);
        $this->assertSame(1, EmailLog::where('order_number', 'ORD-W-0205')->count());
        $this->assertDatabaseHas('email_logs', [
            'order_number' => 'ORD-W-0205',
            'status'       => EmailLog::STATUS_SENT,
            'attempts'     => 2,
        ]);
    }

    public function test_it_skips_stale_historical_orders_unless_all_option_is_used(): void
    {
        Mail::fake();
        $oldDate = now()->subDays(45);

        DB::table('order_headers')->insert([
            'order_number'   => 'ORD-W-0099',
            'courier_status' => 'Delivered',
            'customer_name'  => 'Old Order',
            'customer_email' => 'old@example.com',
            'created_at'     => $oldDate,
            'updated_at'     => $oldDate,
        ]);

        $this->artisan('orders:send-delivered-review-emails')->assertExitCode(0);
        Mail::assertNothingSent();

        $this->artisan('orders:send-delivered-review-emails', ['--all' => true])->assertExitCode(0);
        Mail::assertSent(OrderDeliveredReviewMail::class, 1);
    }

    public function test_command_is_scheduled_every_four_hours(): void
    {
        $schedule = app(Schedule::class);
        $events = collect($schedule->events())->filter(
            fn ($event) => str_contains((string) $event->command, 'orders:send-delivered-review-emails')
        );

        $this->assertCount(1, $events);
        $this->assertSame('0 */4 * * *', $events->first()->expression);
    }
}
