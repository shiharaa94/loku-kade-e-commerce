<?php

namespace Tests\Feature;

use App\Models\Configuration;
use App\Models\Coupon;
use App\Models\EmailLog;
use App\Models\OrderHeader;
use App\Models\Product;
use App\Models\Shipping;
use App\Models\Stock;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CouponCheckoutTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('configurations');
        Schema::dropIfExists('email_logs');
        Schema::dropIfExists('order_details');
        Schema::dropIfExists('order_headers');
        Schema::dropIfExists('coupons');
        Schema::dropIfExists('stocks');
        Schema::dropIfExists('shippings');
        Schema::dropIfExists('products');

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('product_name');
            $table->text('short_description')->nullable();
            $table->string('main_image')->nullable();
            $table->boolean('is_catalog_visible')->default(true);
            $table->unsignedBigInteger('category_id')->nullable();
            $table->timestamps();
        });

        Schema::create('stocks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->decimal('cost_price', 10, 2)->default(1000);
            $table->decimal('selling_price', 10, 2)->default(3000);
            $table->decimal('discount', 10, 2)->default(0);
            $table->tinyInteger('dis_status')->default(0);
            $table->integer('quantity')->default(10);
            $table->timestamps();
        });

        Schema::create('shippings', function (Blueprint $table) {
            $table->id();
            $table->string('type');
            $table->decimal('amount', 10, 2)->default(350);
            $table->timestamps();
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('bulk_code', 50)->default('BLK-TEST-001');
            $table->string('discount_type', 20)->default('percentage');
            $table->decimal('discount_value', 10, 2)->default(10.00);
            $table->boolean('has_min_cart_value')->default(false);
            $table->decimal('min_cart_value', 12, 2)->nullable();
            $table->date('expiry_date');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_used')->default(false);
            $table->timestamp('used_at')->nullable();
            $table->string('used_order_number', 100)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('order_headers', function (Blueprint $table) {
            $table->id();
            $table->date('dispatch_date')->nullable();
            $table->string('order_number', 64)->unique();
            $table->string('secure_token', 64)->nullable()->unique();
            $table->string('tracking_number', 100)->nullable();
            $table->decimal('total_amount', 10, 2);
            $table->decimal('discount', 10, 2)->default(0);
            $table->integer('agent_id')->default(1);
            $table->integer('upload')->default(0);
            $table->string('courier_status')->default('Pending');
            $table->string('payment_type')->default('COD');
            $table->string('receipt_number')->nullable();
            $table->string('receipt_image')->nullable();
            $table->string('shipping_type')->nullable();
            $table->decimal('shipping_cost', 8, 2)->nullable();
            $table->string('fulfillment_type')->default('direct');
            $table->decimal('commission', 10, 2)->default(0);
            $table->string('customer_name');
            $table->string('customer_email')->nullable();
            $table->string('customer_address');
            $table->string('customer_city');
            $table->string('customer_pri_mobile');
            $table->string('customer_sec_mobile')->nullable();
            $table->integer('notify')->default(0);
            $table->string('status_type')->nullable();
            $table->timestamp('status_updated_at')->nullable();
            $table->timestamps();
        });

        Schema::create('order_details', function (Blueprint $table) {
            $table->id();
            $table->string('order_number');
            $table->integer('product_id');
            $table->unsignedBigInteger('stock_id')->nullable();
            $table->string('product_name');
            $table->decimal('cost_price', 10, 2);
            $table->decimal('selling_price', 10, 2);
            $table->integer('quantity');
            $table->decimal('amount', 10, 2);
            $table->integer('agent_id');
            $table->integer('exchange')->default(0);
            $table->string('exchange_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('configurations', function (Blueprint $table) {
            $table->id();
            $table->string('key');
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Shipping::create(['type' => 'Courier', 'amount' => 350.00]);
        $migration = require database_path('migrations/2026_12_08_000001_create_email_logs_table.php');
        $migration->up();
        RateLimiter::clear('coupon-validate:127.0.0.1');
    }

    private function seedProduct(float $price = 3000.00, int $qty = 10): array
    {
        $product = Product::create(['product_name' => 'Test Watch']);
        $stock = Stock::create([
            'product_id'    => $product->id,
            'cost_price'    => 1500.00,
            'selling_price' => $price,
            'quantity'      => $qty,
        ]);

        return [$product, $stock];
    }

    public function test_valid_percentage_coupon_validates_applies_and_can_only_be_used_once(): void
    {
        Mail::fake();
        [$product, $stock] = $this->seedProduct(3000.00, 10);

        Coupon::create([
            'code'               => 'LK-ZY5H-SKF5',
            'bulk_code'          => 'BLK-261212-5QZD',
            'discount_type'      => 'percentage',
            'discount_value'     => 10.00,
            'has_min_cart_value' => true,
            'min_cart_value'     => 2500.00,
            'expiry_date'        => now('Asia/Colombo')->addDays(30)->toDateString(),
            'is_active'          => true,
            'is_used'            => false,
        ]);

        // Validate endpoint accepts lowercase/spaces and returns 10% of 3000 = 300
        $valResponse = $this->postJson(route('coupons.validate'), [
            'code'  => ' lk-zy5h-skf5 ',
            'items' => [['quantity' => 1, 'selling_price' => 3000.00]],
        ]);

        $valResponse->assertOk()
            ->assertJson([
                'valid'  => true,
                'coupon' => [
                    'code'            => 'LK-ZY5H-SKF5',
                    'discount_amount' => 300.0,
                    'label'           => '10% OFF',
                ],
            ]);

        // Place first order using the coupon
        $orderPayload = [
            'customer_name'       => 'Kasun Perera',
            'customer_email'      => 'kasun@example.com',
            'customer_address'    => 'No 12, Main Rd',
            'customer_city'       => 'Colombo',
            'customer_pri_mobile' => '0771234567',
            'shipping_type'       => 'Courier',
            'payment_type'        => 'COD',
            'coupon_code'         => 'lk-zy5h-skf5',
            'items'               => [
                [
                    'product_id'    => $product->id,
                    'stock_id'      => $stock->id,
                    'quantity'      => 1,
                    'selling_price' => 3000.00,
                ],
            ],
        ];

        $firstOrderRes = $this->postJson(route('orders.store'), $orderPayload);
        $firstOrderRes->assertOk()
            ->assertJson([
                'status'          => 200,
                'order_number'    => 'ORD-W-0001',
                'total_amount'    => 2700,
                'coupon_discount' => 300,
            ]);

        $this->assertDatabaseHas('order_headers', [
            'order_number' => 'ORD-W-0001',
            'total_amount' => 2700.00,
            'discount'     => 300.00,
        ]);

        $coupon = Coupon::where('code', 'LK-ZY5H-SKF5')->first();
        $this->assertTrue($coupon->is_used);
        $this->assertNotNull($coupon->used_at);
        $this->assertSame('ORD-W-0001', $coupon->used_order_number);

        // Second validation attempt must reject used coupon
        $this->postJson(route('coupons.validate'), [
            'code'  => 'LK-ZY5H-SKF5',
            'items' => [['quantity' => 1, 'selling_price' => 3000.00]],
        ])->assertStatus(422)
          ->assertJson(['valid' => false]);

        // Second checkout attempt with same coupon must reject with 422 and NOT create order or deduct stock
        $secondOrderRes = $this->postJson(route('orders.store'), $orderPayload);
        $secondOrderRes->assertStatus(422)
            ->assertJson(['status' => 422]);

        $this->assertSame(1, OrderHeader::count());
        $this->assertSame(9, $stock->fresh()->quantity);
    }

    public function test_it_rejects_invalid_inactive_expired_and_below_min_cart_coupons(): void
    {
        // Unknown code
        $this->postJson(route('coupons.validate'), [
            'code'     => 'DOES-NOT-EXIST',
            'subtotal' => 5000,
        ])->assertStatus(422);

        // Inactive
        Coupon::create([
            'code'           => 'INACTIVE-01',
            'bulk_code'      => 'BLK-1',
            'discount_type'  => 'fixed',
            'discount_value' => 500,
            'expiry_date'    => now('Asia/Colombo')->addDays(10)->toDateString(),
            'is_active'      => false,
            'is_used'        => false,
        ]);
        $this->postJson(route('coupons.validate'), [
            'code'     => 'INACTIVE-01',
            'subtotal' => 5000,
        ])->assertStatus(422);

        // Expired yesterday
        Coupon::create([
            'code'           => 'EXPIRED-01',
            'bulk_code'      => 'BLK-1',
            'discount_type'  => 'fixed',
            'discount_value' => 500,
            'expiry_date'    => now('Asia/Colombo')->subDay()->toDateString(),
            'is_active'      => true,
            'is_used'        => false,
        ]);
        $this->postJson(route('coupons.validate'), [
            'code'     => 'EXPIRED-01',
            'subtotal' => 5000,
        ])->assertStatus(422);

        // Expiring today should still be valid
        Coupon::create([
            'code'           => 'TODAY-01',
            'bulk_code'      => 'BLK-1',
            'discount_type'  => 'fixed',
            'discount_value' => 500,
            'expiry_date'    => now('Asia/Colombo')->toDateString(),
            'is_active'      => true,
            'is_used'        => false,
        ]);
        $this->postJson(route('coupons.validate'), [
            'code'     => 'TODAY-01',
            'subtotal' => 5000,
        ])->assertOk()->assertJson(['valid' => true, 'coupon' => ['discount_amount' => 500.0]]);
    }

    public function test_it_enforces_minimum_cart_value_on_coupons(): void
    {
        // Below minimum cart value
        Coupon::create([
            'code'               => 'MINCART-2500',
            'bulk_code'          => 'BLK-1',
            'discount_type'      => 'percentage',
            'discount_value'     => 10,
            'has_min_cart_value' => true,
            'min_cart_value'     => 2500,
            'expiry_date'        => now('Asia/Colombo')->addDays(5)->toDateString(),
            'is_active'          => true,
            'is_used'            => false,
        ]);
        $this->postJson(route('coupons.validate'), [
            'code'     => 'MINCART-2500',
            'subtotal' => 2499,
        ])->assertStatus(422);

        $this->postJson(route('coupons.validate'), [
            'code'     => 'MINCART-2500',
            'subtotal' => 2500,
        ])->assertOk()->assertJson(['valid' => true, 'coupon' => ['discount_amount' => 250.0]]);
    }

    public function test_percentage_coupon_combines_properly_with_multi_buy_discount(): void
    {
        Mail::fake();
        [$product, $stock] = $this->seedProduct(1500.00, 10);

        Configuration::create(['key' => 'web_discount_enabled', 'value' => '1']);
        Configuration::create(['key' => 'web_discount_type', 'value' => 'fixed']);
        Configuration::create(['key' => 'web_discount_value', 'value' => '250']);
        Configuration::create(['key' => 'web_discount_min_amount', 'value' => '0']);

        Coupon::create([
            'code'           => 'MULTI-10',
            'bulk_code'      => 'BLK-1',
            'discount_type'  => 'percentage',
            'discount_value' => 10.00,
            'expiry_date'    => now('Asia/Colombo')->addDays(5)->toDateString(),
            'is_active'      => true,
            'is_used'        => false,
        ]);

        // Qty 2 @ 1500 = 3000 subtotal. Multi-buy discount = (2 - 1) * 250 = 250 -> 2750 payable before coupon.
        // 10% of 2750 = 275 -> final total = 2475.
        $res = $this->postJson(route('orders.store'), [
            'customer_name'       => 'Nimali Silva',
            'customer_email'      => 'nimali@example.com',
            'customer_address'    => '45 Lake Rd',
            'customer_city'       => 'Kandy',
            'customer_pri_mobile' => '0779876543',
            'shipping_type'       => 'Courier',
            'payment_type'        => 'COD',
            'coupon_code'         => 'MULTI-10',
            'items'               => [
                [
                    'product_id'    => $product->id,
                    'stock_id'      => $stock->id,
                    'quantity'      => 2,
                    'selling_price' => 1500.00,
                ],
            ],
        ]);

        $res->assertOk()->assertJson([
            'status'             => 200,
            'total_amount'       => 2475,
            'multi_buy_discount' => 250,
            'coupon_discount'    => 275,
            'discount'           => 525,
        ]);

        $this->assertDatabaseHas('order_headers', [
            'order_number' => 'ORD-W-0001',
            'total_amount' => 2475.00,
            'discount'     => 525.00,
        ]);
    }

    public function test_multi_buy_discount_saves_to_order_header_discount_column_without_coupon(): void
    {
        Mail::fake();
        [$product, $stock] = $this->seedProduct(1480.00, 10);

        Configuration::create(['key' => 'web_discount_enabled', 'value' => '1']);
        Configuration::create(['key' => 'web_discount_type', 'value' => 'fixed']);
        Configuration::create(['key' => 'web_discount_value', 'value' => '250']);
        Configuration::create(['key' => 'web_discount_min_amount', 'value' => '0']);

        // Qty 2 @ 1480 = 2960 subtotal. Multi-buy discount = 250 -> total = 2710.
        $res = $this->postJson(route('orders.store'), [
            'customer_name'       => 'Shihara Anjana',
            'customer_email'      => 'shihara@example.com',
            'customer_address'    => 'No 19, Kantale',
            'customer_city'       => 'Kantale',
            'customer_pri_mobile' => '0788065687',
            'shipping_type'       => 'Courier',
            'payment_type'        => 'COD',
            'items'               => [
                [
                    'product_id'    => $product->id,
                    'stock_id'      => $stock->id,
                    'quantity'      => 2,
                    'selling_price' => 1480.00,
                ],
            ],
        ]);

        $res->assertOk()->assertJson([
            'status'             => 200,
            'total_amount'       => 2710,
            'multi_buy_discount' => 250,
            'coupon_discount'    => 0,
            'discount'           => 250,
        ]);

        $this->assertDatabaseHas('order_headers', [
            'order_number' => 'ORD-W-0001',
            'total_amount' => 2710.00,
            'discount'     => 250.00,
        ]);

        $order = OrderHeader::where('order_number', 'ORD-W-0001')->first();
        $html = (new \App\Mail\OrderPlacedMail($order->load('details')))->render();
        $this->assertStringContainsString('Multi-Buy Discount:', $html);
        $this->assertStringContainsString('-Rs. 250.00', $html);
        $this->assertStringNotContainsString('Coupon Discount:', $html);
    }

    public function test_web_discount_configuration_respects_enabled_type_and_min_amount(): void
    {
        // Disabled -> 0 even for qty 3
        Configuration::create(['key' => 'web_discount_enabled', 'value' => '0']);
        Configuration::create(['key' => 'web_discount_type', 'value' => 'fixed']);
        Configuration::create(['key' => 'web_discount_value', 'value' => '250']);
        Configuration::create(['key' => 'web_discount_min_amount', 'value' => '0']);

        $this->assertSame(0.0, Configuration::calculateMultiBuyDiscount(4500.0, 3));

        // Enabled fixed -> (qty - 1) * 250
        Configuration::where('key', 'web_discount_enabled')->update(['value' => '1']);
        $this->assertSame(500.0, Configuration::calculateMultiBuyDiscount(4500.0, 3));
        $this->assertSame(0.0, Configuration::calculateMultiBuyDiscount(1500.0, 1));

        // Minimum cart amount check
        Configuration::where('key', 'web_discount_min_amount')->update(['value' => '5000']);
        $this->assertSame(0.0, Configuration::calculateMultiBuyDiscount(4500.0, 3));
        $this->assertSame(500.0, Configuration::calculateMultiBuyDiscount(5000.0, 3));

        // Percentage mode
        Configuration::where('key', 'web_discount_type')->update(['value' => 'percentage']);
        Configuration::where('key', 'web_discount_value')->update(['value' => '10']);
        Configuration::where('key', 'web_discount_min_amount')->update(['value' => '0']);
        $this->assertSame(450.0, Configuration::calculateMultiBuyDiscount(4500.0, 2));
    }

    public function test_it_rate_limits_coupon_attempts_after_5_tries_for_2_minutes(): void
    {
        RateLimiter::clear('coupon-validate:127.0.0.1');

        for ($i = 1; $i <= 5; $i++) {
            $res = $this->postJson(route('coupons.validate'), [
                'code'     => "FAKE-CODE-{$i}",
                'subtotal' => 3000,
            ]);

            $res->assertStatus(422)
                ->assertJson([
                    'valid'              => false,
                    'remaining_attempts' => 5 - $i,
                ]);
        }

        // 6th attempt must be blocked with HTTP 429 and ~2 minute cooldown
        $blocked = $this->postJson(route('coupons.validate'), [
            'code'     => 'FAKE-CODE-6',
            'subtotal' => 3000,
        ]);

        $blocked->assertStatus(429)
            ->assertJson([
                'valid'              => false,
                'rate_limited'       => true,
                'remaining_attempts' => 0,
            ]);

        $retryAfter = $blocked->json('retry_after');
        $this->assertGreaterThan(60, $retryAfter);
        $this->assertLessThanOrEqual(120, $retryAfter);

        // Travel forward 2 minutes and 1 second -> attempts allowed again
        $this->travel(121)->seconds();

        $afterWait = $this->postJson(route('coupons.validate'), [
            'code'     => 'FAKE-CODE-7',
            'subtotal' => 3000,
        ]);
        $afterWait->assertStatus(422)
            ->assertJson(['remaining_attempts' => 4]);
    }

    public function test_checkout_records_order_placed_email_in_email_logs(): void
    {
        Mail::fake();
        [$product, $stock] = $this->seedProduct(2000.00, 10);

        $res = $this->postJson(route('orders.store'), [
            'customer_name'       => 'Amal Perera',
            'customer_email'      => 'amal@example.com',
            'customer_address'    => '10 Galle Rd',
            'customer_city'       => 'Galle',
            'customer_pri_mobile' => '0712345678',
            'shipping_type'       => 'Courier',
            'payment_type'        => 'COD',
            'items'               => [
                [
                    'product_id'    => $product->id,
                    'stock_id'      => $stock->id,
                    'quantity'      => 1,
                    'selling_price' => 2000.00,
                ],
            ],
        ]);

        $res->assertOk();

        $this->assertDatabaseHas('email_logs', [
            'order_number'    => 'ORD-W-0001',
            'email_type'      => EmailLog::TYPE_ORDER_PLACED,
            'recipient_email' => 'amal@example.com',
            'status'          => EmailLog::STATUS_SENT,
            'attempts'        => 1,
        ]);
    }

    public function test_checkout_ignores_tampered_client_price_and_uses_authoritative_stock_price(): void
    {
        Mail::fake();
        $product = Product::create(['product_name' => 'Smart Blender']);
        $stock = Stock::create([
            'product_id'    => $product->id,
            'cost_price'    => 1800.00,
            'selling_price' => 3500.00,
            'discount'      => 500.00,
            'dis_status'    => 1,
            'quantity'      => 10,
        ]);

        // Attempt checkout with tampered selling_price = 1.00 (effective server price is 3500 - 500 = 3000)
        $res = $this->postJson(route('orders.store'), [
            'customer_name'       => 'Security Test',
            'customer_email'      => 'sec@example.com',
            'customer_address'    => '1 Main St',
            'customer_city'       => 'Colombo',
            'customer_pri_mobile' => '0770001122',
            'shipping_type'       => 'Courier',
            'payment_type'        => 'COD',
            'items'               => [
                [
                    'product_id'    => $product->id,
                    'stock_id'      => $stock->id,
                    'quantity'      => 2,
                    'selling_price' => 1.00,
                ],
            ],
        ]);

        $res->assertOk()->assertJson([
            'status'       => 200,
            'total_amount' => 6000,
        ]);

        $this->assertDatabaseHas('order_headers', [
            'order_number' => 'ORD-W-0001',
            'total_amount' => 6000.00,
        ]);

        $this->assertDatabaseHas('order_details', [
            'order_number'  => 'ORD-W-0001',
            'product_id'    => $product->id,
            'selling_price' => 3000.00,
            'amount'        => 6000.00,
        ]);
    }

    public function test_public_test_delivery_simulation_route_is_removed(): void
    {
        $this->get('/test/orders/ORD-W-0001/deliver')->assertNotFound();
    }
}
