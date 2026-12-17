<?php

namespace Tests\Feature;

use App\Mail\OrderDispatchedMail;
use App\Models\EmailLog;
use App\Models\OrderDetails;
use App\Models\OrderHeader;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SendOrderDispatchEmailsTest extends TestCase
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

        $migration = require database_path('migrations/2026_12_08_000001_create_email_logs_table.php');
        $migration->up();
    }

    public function test_it_sends_dispatch_email_once_for_dispatched_platform_orders_and_logs_in_db(): void
    {
        Mail::fake();

        $order = OrderHeader::create([
            'order_number'        => 'ORD-W-0101',
            'tracking_number'     => 'D14883919',
            'dispatch_date'       => now()->toDateString(),
            'courier_status'      => 'Dispatched',
            'total_amount'        => 3500.00,
            'agent_id'            => 1,
            'customer_name'       => 'Kasun Perera',
            'customer_email'      => 'kasun@example.com',
            'customer_address'    => '123 Main Street',
            'customer_city'       => 'Colombo',
            'customer_pri_mobile' => '0771234567',
            'payment_type'        => 'COD',
        ]);

        OrderDetails::create([
            'order_number'  => $order->order_number,
            'product_name'  => 'Smart Watch',
            'selling_price' => 3500.00,
            'quantity'      => 1,
            'amount'        => 3500.00,
            'agent_id'      => 1,
        ]);

        // Verify email view renders without errors
        $mailable = new OrderDispatchedMail($order->fresh('details'));
        $rendered = $mailable->render();
        $this->assertStringContainsString('ORD-W-0101', $rendered);
        $this->assertStringContainsString('D14883919', $rendered);
        $this->assertStringContainsString('Smart Watch', $rendered);

        // First run sends the email and logs it
        $this->artisan('orders:send-dispatch-emails')->assertExitCode(0);

        Mail::assertSent(OrderDispatchedMail::class, 1);
        Mail::assertSent(OrderDispatchedMail::class, function (OrderDispatchedMail $mail) {
            return $mail->hasTo('kasun@example.com')
                && $mail->order->order_number === 'ORD-W-0101'
                && $mail->courierProviderName === 'Citypak by Advantis';
        });

        $this->assertDatabaseHas('email_logs', [
            'order_number'    => 'ORD-W-0101',
            'email_type'      => EmailLog::TYPE_ORDER_DISPATCHED,
            'recipient_email' => 'kasun@example.com',
            'tracking_number' => 'D14883919',
            'courier_status'  => 'Dispatched',
            'status'          => EmailLog::STATUS_SENT,
            'attempts'        => 1,
        ]);

        // Second run must NOT send the email again
        $this->artisan('orders:send-dispatch-emails')->assertExitCode(0);
        Mail::assertSent(OrderDispatchedMail::class, 1);
        $this->assertSame(1, EmailLog::where('order_number', 'ORD-W-0101')->count());
    }

    public function test_it_ignores_non_platform_pending_delivered_and_cancelled_orders(): void
    {
        Mail::fake();

        // Non-platform order (POS/agent order)
        OrderHeader::create([
            'order_number'   => 'ORD-5-0001',
            'courier_status' => 'Dispatched',
            'dispatch_date'  => now()->toDateString(),
            'customer_name'  => 'Agent Customer',
            'customer_email' => 'agent-cust@example.com',
        ]);

        // Pending platform order
        OrderHeader::create([
            'order_number'   => 'ORD-W-0102',
            'courier_status' => 'Pending',
            'customer_name'  => 'Pending Customer',
            'customer_email' => 'pending@example.com',
        ]);

        // Already delivered platform order
        OrderHeader::create([
            'order_number'   => 'ORD-W-0103',
            'courier_status' => 'Delivered',
            'dispatch_date'  => now()->toDateString(),
            'customer_name'  => 'Delivered Customer',
            'customer_email' => 'delivered@example.com',
        ]);

        // Cancelled platform order
        OrderHeader::create([
            'order_number'   => 'ORD-W-0104',
            'courier_status' => 'Cancelled',
            'dispatch_date'  => now()->toDateString(),
            'customer_name'  => 'Cancelled Customer',
            'customer_email' => 'cancelled@example.com',
        ]);

        // Dispatched platform order without email
        OrderHeader::create([
            'order_number'   => 'ORD-W-0105',
            'courier_status' => 'Dispatched',
            'dispatch_date'  => now()->toDateString(),
            'customer_name'  => 'No Email Customer',
            'customer_email' => '',
        ]);

        $this->artisan('orders:send-dispatch-emails')->assertExitCode(0);

        Mail::assertNothingSent();
        $this->assertSame(0, EmailLog::count());
    }

    public function test_it_logs_failed_send_and_retries_without_duplicate_log_rows(): void
    {
        OrderHeader::create([
            'order_number'   => 'ORD-W-0106',
            'courier_status' => 'Shipped',
            'dispatch_date'  => now()->toDateString(),
            'customer_name'  => 'Nimali Silva',
            'customer_email' => 'nimali@example.com',
        ]);

        Mail::extend('failing', function () {
            throw new \RuntimeException('SMTP connection timed out');
        });
        config([
            'mail.mailers.failing' => ['transport' => 'failing'],
            'mail.default' => 'failing',
        ]);

        $this->artisan('orders:send-dispatch-emails')->assertExitCode(1);

        $this->assertDatabaseHas('email_logs', [
            'order_number'  => 'ORD-W-0106',
            'email_type'    => EmailLog::TYPE_ORDER_DISPATCHED,
            'status'        => EmailLog::STATUS_FAILED,
            'attempts'      => 1,
            'error_message' => 'SMTP connection timed out',
        ]);

        // Now allow Mail::fake() to succeed on retry
        Mail::fake();
        $this->artisan('orders:send-dispatch-emails')->assertExitCode(0);

        Mail::assertSent(OrderDispatchedMail::class, 1);
        $this->assertSame(1, EmailLog::where('order_number', 'ORD-W-0106')->count());
        $this->assertDatabaseHas('email_logs', [
            'order_number' => 'ORD-W-0106',
            'status'       => EmailLog::STATUS_SENT,
            'attempts'     => 2,
        ]);
    }

    public function test_it_skips_stale_historical_orders_unless_all_option_is_used(): void
    {
        Mail::fake();

        $oldDate = now()->subDays(45);

        $staleOrder = new OrderHeader([
            'order_number'   => 'ORD-W-0010',
            'courier_status' => 'Dispatched',
            'dispatch_date'  => $oldDate->toDateString(),
            'customer_name'  => 'Old Order',
            'customer_email' => 'old@example.com',
        ]);
        $staleOrder->created_at = $oldDate;
        $staleOrder->updated_at = $oldDate;
        $staleOrder->save();

        $this->artisan('orders:send-dispatch-emails')->assertExitCode(0);
        Mail::assertNothingSent();

        $this->artisan('orders:send-dispatch-emails', ['--all' => true])->assertExitCode(0);
        Mail::assertSent(OrderDispatchedMail::class, 1);
    }

    public function test_command_is_scheduled_every_four_hours(): void
    {
        $schedule = app(Schedule::class);
        $events = collect($schedule->events())->filter(
            fn ($event) => str_contains((string) $event->command, 'orders:send-dispatch-emails')
        );

        $this->assertCount(1, $events);
        $this->assertSame('0 */4 * * *', $events->first()->expression);
    }

    public function test_it_also_matches_dispatch_and_first_mile_receive_scan_statuses_without_dispatch_date(): void
    {
        Mail::fake();

        OrderHeader::create([
            'order_number'   => 'ORD-W-0110',
            'courier_status' => 'Dispatch',
            'customer_name'  => 'Dispatch Customer',
            'customer_email' => 'dispatch-only@example.com',
        ]);

        OrderHeader::create([
            'order_number'   => 'ORD-W-0111',
            'courier_status' => 'FIRST MILE RECEIVE SCAN',
            'customer_name'  => 'First Mile Customer',
            'customer_email' => 'firstmile@example.com',
        ]);

        $this->artisan('orders:send-dispatch-emails')->assertExitCode(0);

        Mail::assertSent(OrderDispatchedMail::class, 2);
        $this->assertDatabaseHas('email_logs', [
            'order_number' => 'ORD-W-0110',
            'email_type'   => EmailLog::TYPE_ORDER_DISPATCHED,
            'status'       => EmailLog::STATUS_SENT,
        ]);
        $this->assertDatabaseHas('email_logs', [
            'order_number' => 'ORD-W-0111',
            'email_type'   => EmailLog::TYPE_ORDER_DISPATCHED,
            'status'       => EmailLog::STATUS_SENT,
        ]);
    }
}
