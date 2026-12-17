<?php

namespace Tests\Feature;

use App\Models\OrderDetails;
use App\Models\OrderHeader;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('product_reviews');
        Schema::dropIfExists('order_details');
        Schema::dropIfExists('order_headers');
        Schema::dropIfExists('products');
        Schema::dropIfExists('users');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('username')->nullable();
            $table->integer('role_id')->default(6);
            $table->string('email')->unique();
            $table->string('password');
            $table->integer('status')->default(1);
            $table->string('otp', 10)->nullable();
            $table->timestamp('otp_expires_at')->nullable();
            $table->string('google_id')->nullable();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('product_name');
            $table->timestamps();
        });

        Schema::create('order_headers', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 64)->unique();
            $table->string('secure_token', 64)->nullable()->unique();
            $table->string('tracking_number', 100)->nullable();
            $table->decimal('total_amount', 10, 2)->default(0);
            $table->string('courier_status')->default('Delivered');
            $table->string('customer_name')->nullable();
            $table->string('customer_email')->nullable();
            $table->string('customer_city')->nullable();
            $table->string('customer_pri_mobile')->nullable();
            $table->string('customer_sec_mobile')->nullable();
            $table->timestamps();
        });

        Schema::create('order_details', function (Blueprint $table) {
            $table->id();
            $table->string('order_number');
            $table->unsignedBigInteger('product_id');
            $table->string('product_name');
            $table->decimal('cost_price', 10, 2)->default(0);
            $table->decimal('selling_price', 10, 2)->default(0);
            $table->integer('quantity')->default(1);
            $table->decimal('amount', 10, 2)->default(0);
            $table->integer('agent_id')->default(1);
            $table->integer('exchange')->default(0);
            $table->timestamps();
        });

        Schema::create('product_reviews', function (Blueprint $table) {
            $table->id();
            $table->string('order_number')->nullable();
            $table->unsignedBigInteger('product_id');
            $table->string('customer_name')->nullable();
            $table->integer('rating');
            $table->text('comment')->nullable();
            $table->timestamps();
        });
    }

    public function test_guest_buyer_can_review_purchased_product_but_cannot_inject_unrelated_product(): void
    {
        $boughtProduct = Product::create(['product_name' => 'Bought Watch']);
        $unrelatedProduct = Product::create(['product_name' => 'Unrelated Blender']);

        $order = OrderHeader::create([
            'order_number'  => 'ORD-W-0500',
            'secure_token'  => 'guest-review-token-500',
            'customer_name' => 'Guest Buyer',
            'total_amount'  => 2500,
        ]);

        OrderDetails::create([
            'order_number'  => $order->order_number,
            'product_id'    => $boughtProduct->id,
            'product_name'  => $boughtProduct->product_name,
            'selling_price' => 2500,
            'quantity'      => 1,
            'amount'        => 2500,
        ]);

        $res = $this->post(route('orders.submitReviews', $order->secure_token), [
            'ratings' => [
                $boughtProduct->id    => 5,
                $unrelatedProduct->id => 1,
            ],
            'comments' => [
                $boughtProduct->id    => 'Great watch!',
                $unrelatedProduct->id => 'Spam review',
            ],
        ]);

        $res->assertRedirect();
        $res->assertSessionHas('success');

        $this->assertDatabaseHas('product_reviews', [
            'order_number' => 'ORD-W-0500',
            'product_id'   => $boughtProduct->id,
            'rating'       => 5,
        ]);

        $this->assertDatabaseMissing('product_reviews', [
            'order_number' => 'ORD-W-0500',
            'product_id'   => $unrelatedProduct->id,
        ]);
    }

    public function test_forgot_password_does_not_enumerate_emails_and_verify_otp_locks_after_5_failures(): void
    {
        Mail::fake();
        RateLimiter::clear('otp-verify:user@example.com|127.0.0.1');

        $user = User::create([
            'first_name' => 'Test',
            'last_name'  => 'User',
            'email'      => 'user@example.com',
            'password'   => Hash::make('secret123'),
            'role_id'    => 6,
            'otp'        => '654321',
            'otp_expires_at' => now()->addMinutes(10),
        ]);

        // Unknown email redirects identically with neutral message
        $unknownRes = $this->post(route('password.otp'), ['email' => 'nobody@example.com']);
        $unknownRes->assertRedirect(route('password.verify'));
        $unknownRes->assertSessionHas('success', 'If an account exists for that email, a verification OTP has been sent.');

        // 5 invalid OTP attempts invalidate the stored OTP
        for ($i = 1; $i <= 5; $i++) {
            $this->withSession(['reset_email' => 'user@example.com'])
                ->post('/verify-otp', ['otp' => '00000' . $i])
                ->assertSessionHasErrors('otp');
        }

        $user->refresh();
        $this->assertNull($user->otp);
        $this->assertNull($user->otp_expires_at);
    }

    public function test_public_track_order_does_not_return_wildcard_cors(): void
    {
        $res = $this->getJson('/api/track-order?query=ORD-W-9999');
        $res->assertStatus(404);
        $this->assertNotSame('*', $res->headers->get('Access-Control-Allow-Origin'));
    }
}
