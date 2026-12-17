<?php

namespace App\Http\Controllers;

use App\Models\Configuration;
use App\Models\Coupon;
use App\Models\EmailLog;
use App\Models\OrderDetails;
use App\Models\OrderHeader;
use App\Models\Product;
use App\Models\Shipping;
use App\Models\Stock;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    private function trackJsonResponse(Request $request, array $payload, int $status = 200)
    {
        $origin = (string) $request->headers->get('Origin', '');
        $appOrigin = rtrim((string) config('app.url', 'https://lokukade.lk'), '/');
        $allowedOrigins = array_unique(array_filter([
            'https://lokukade.lk',
            'https://www.lokukade.lk',
            $appOrigin,
        ]));
        $allowOrigin = in_array($origin, $allowedOrigins, true) ? $origin : $appOrigin;

        return response()->json($payload, $status)->header('Access-Control-Allow-Origin', $allowOrigin);
    }

    public function publicTrackOrder(Request $request)
    {
        $queryStr = trim((string) $request->input('query'));

        if (empty($queryStr)) {
            return $this->trackJsonResponse($request, [
                'status' => 400,
                'message' => 'Please enter a tracking number, order number, or mobile number.'
            ], 400);
        }

        // Clean query: remove non-digits if checking for mobile
        $cleanPhone = preg_replace('/\D+/', '', $queryStr);

        // Search by tracking_number, order_number, or phone
        $orders = OrderHeader::where(function ($q) use ($queryStr, $cleanPhone) {
            $q->where('order_number', $queryStr)
                ->orWhere('tracking_number', $queryStr);
            
            if (strlen($cleanPhone) >= 9) {
                $phoneSuffix = substr($cleanPhone, -9);
                $q->orWhere('customer_pri_mobile', 'like', '%' . $phoneSuffix)
                  ->orWhere('customer_sec_mobile', 'like', '%' . $phoneSuffix);
            }
        })
        ->orderBy('created_at', 'desc')
        ->take(5)
        ->get();

        if ($orders->isEmpty()) {
            return $this->trackJsonResponse($request, [
                'status' => 404,
                'message' => 'No orders found matching your search. Please double check details.'
            ], 404);
        }

        $maskNameFunc = function ($name) {
            $parts = explode(' ', trim($name));
            $maskedParts = array_map(function ($part) {
                $len = strlen($part);
                if ($len <= 2) {
                    return $part;
                }
                return substr($part, 0, 1) . str_repeat('*', $len - 2) . substr($part, -1);
            }, $parts);
            return implode(' ', $maskedParts);
        };

        $results = $orders->map(function ($order) use ($maskNameFunc) {
            $items = OrderDetails::where('order_number', $order->order_number)
                ->get()
                ->map(function ($detail) {
                    return [
                        'product_name' => $detail->product_name,
                        'quantity' => $detail->quantity,
                        'selling_price' => $detail->selling_price,
                        'amount' => $detail->amount
                    ];
                });

            $shippingType = strtolower(trim($order->shipping_type ?? 'courier'));
            $isShippingAvailable = ($shippingType === 'courier' || !empty($order->tracking_number));

            $liveTracking = null;
            if ($isShippingAvailable && !empty($order->tracking_number)) {
                $liveTracking = \App\Services\LogisticsTrackingService::track($order->tracking_number);
            }

            return [
                'order_number' => $order->order_number,
                'tracking_number' => $order->tracking_number ?: 'Not Dispatched Yet',
                'customer_name' => $maskNameFunc($order->customer_name),
                'customer_city' => $order->customer_city,
                'total_amount' => $order->total_amount,
                'courier_status' => $liveTracking['status_formatted'] ?? ($order->courier_status ?: 'Pending'),
                'shipping_type' => $order->shipping_type ?? 'Courier',
                'fulfillment_type' => $order->fulfillment_type ?: 'direct',
                'is_shipping_available' => $isShippingAvailable,
                'live_tracking' => $liveTracking,
                'created_at' => $order->created_at ? $order->created_at->format('Y-m-d') : null,
                'items' => $items
            ];
        });

        return $this->trackJsonResponse($request, [
            'status' => 200,
            'orders' => $results
        ]);
    }

    private const COUPON_MAX_ATTEMPTS = 5;
    private const COUPON_DECAY_SECONDS = 120;

    private function couponRateLimitKey(Request $request): string
    {
        return 'coupon-validate:' . ($request->ip() ?? 'unknown');
    }

    private function formatWaitTime(int $seconds): string
    {
        $mins = intdiv($seconds, 60);
        $secs = $seconds % 60;
        if ($mins > 0) {
            return $secs > 0 ? "{$mins}m {$secs}s" : "{$mins} minute(s)";
        }
        return "{$secs}s";
    }

    public function validateCoupon(Request $request)
    {
        $rateKey = $this->couponRateLimitKey($request);

        if (RateLimiter::tooManyAttempts($rateKey, self::COUPON_MAX_ATTEMPTS)) {
            $retryAfter = max(1, RateLimiter::availableIn($rateKey));
            return response()->json([
                'valid'              => false,
                'rate_limited'       => true,
                'retry_after'        => $retryAfter,
                'remaining_attempts' => 0,
                'message'            => 'Too many coupon attempts. Please try again in ' . $this->formatWaitTime($retryAfter) . '.',
            ], 429);
        }

        $request->validate([
            'code'                  => 'required|string|max:50',
            'items'                 => 'nullable|array',
            'items.*.quantity'      => 'required_with:items|integer|min:1',
            'items.*.selling_price' => 'required_with:items|numeric|min:0',
            'subtotal'              => 'nullable|numeric|min:0',
        ]);

        RateLimiter::hit($rateKey, self::COUPON_DECAY_SECONDS);
        $remaining = RateLimiter::remaining($rateKey, self::COUPON_MAX_ATTEMPTS);
        $retryAfter = $remaining === 0 ? max(1, RateLimiter::availableIn($rateKey)) : 0;

        $normalizedCode = Coupon::normalizeCode($request->input('code'));
        if ($normalizedCode === '') {
            return response()->json([
                'valid'              => false,
                'remaining_attempts' => $remaining,
                'retry_after'        => $retryAfter,
                'message'            => 'Please enter a coupon code.',
            ], 422);
        }

        $coupon = Coupon::where('code', $normalizedCode)->first();
        if (!$coupon) {
            return response()->json([
                'valid'              => false,
                'remaining_attempts' => $remaining,
                'retry_after'        => $retryAfter,
                'message'            => 'Invalid coupon code. Please check and try again.',
            ], 422);
        }

        $subtotal = 0.0;
        $totalQty = 0;

        if (is_array($request->items) && count($request->items) > 0) {
            foreach ($request->items as $item) {
                $qty = (int) ($item['quantity'] ?? 1);
                $price = (float) ($item['selling_price'] ?? 0);
                $subtotal += $qty * $price;
                $totalQty += $qty;
            }
        } elseif ($request->filled('subtotal')) {
            $subtotal = (float) $request->input('subtotal');
            $totalQty = 1;
        }

        $eligibilityError = $coupon->validateEligibility($subtotal);
        if ($eligibilityError !== null) {
            return response()->json([
                'valid'              => false,
                'remaining_attempts' => $remaining,
                'retry_after'        => $retryAfter,
                'message'            => $eligibilityError,
            ], 422);
        }

        $multiBuyDiscount = Configuration::calculateMultiBuyDiscount($subtotal, $totalQty);
        $amountBeforeCoupon = max(0.0, $subtotal - $multiBuyDiscount);
        $discountAmount = $coupon->calculateDiscount($amountBeforeCoupon);

        return response()->json([
            'valid'              => true,
            'remaining_attempts' => $remaining,
            'retry_after'        => $retryAfter,
            'message'            => "Coupon {$coupon->code} applied ({$coupon->discountLabel()})!",
            'coupon'             => [
                'code'               => $coupon->code,
                'discount_type'      => $coupon->discount_type,
                'discount_value'     => (float) $coupon->discount_value,
                'has_min_cart_value' => (bool) $coupon->has_min_cart_value,
                'min_cart_value'     => $coupon->min_cart_value ? (float) $coupon->min_cart_value : null,
                'discount_amount'    => $discountAmount,
                'label'              => $coupon->discountLabel(),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'customer_name'       => 'required|string|max:255',
            'customer_email'      => 'nullable|email|max:255',
            'customer_address'    => 'required|string|max:500',
            'customer_city'       => 'required|string|max:255',
            'customer_pri_mobile' => 'required|string|max:20',
            'customer_sec_mobile' => 'nullable|string|max:20',
            'items'               => 'required|array|min:1',
            'items.*.product_id'  => 'required|exists:products,id',
            'items.*.quantity'    => 'required|integer|min:1',
            'items.*.selling_price' => 'nullable|numeric|min:0',
            'items.*.stock_id'    => 'nullable|integer',
            'shipping_type'       => 'required|string',
            'payment_type'        => 'required|in:COD,Online Transfer',
            'receipt_number'      => 'required_if:payment_type,Online Transfer|nullable|string|max:100',
            'receipt_image'       => 'required_if:payment_type,Online Transfer|nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
            'coupon_code'         => 'nullable|string|max:50',
        ]);

        $defaultAgentId = (int) config('services.default_agent_id', 1);

        DB::beginTransaction();

        try {
            // Find last order for this website agent to increment sequence number
            $lastOrder = OrderHeader::where('agent_id', $defaultAgentId)
                ->where(function ($query) use ($defaultAgentId) {
                    $query->where('order_number', 'like', 'ORD-W-%')
                          ->orWhere('order_number', 'like', "ORD-{$defaultAgentId}-%");
                })
                ->orderBy('id', 'desc')
                ->first();

            $nextSequence = 1;
            if ($lastOrder) {
                $parts = explode('-', $lastOrder->order_number);
                if (count($parts) === 3) {
                    $nextSequence = intval($parts[2]) + 1;
                }
            }

            $orderNumber = sprintf("ORD-W-%04d", $nextSequence);
            $subtotal = 0.0;
            $totalQty = 0;
            $resolvedItems = [];

            // Resolve authoritative product prices and stock rows strictly on the server
            foreach ($request->items as $item) {
                $product = Product::findOrFail($item['product_id']);
                $qty = max(1, intval($item['quantity']));
                $stockId = !empty($item['stock_id']) ? intval($item['stock_id']) : null;
                $stock = $this->resolveAuthoritativeStock((int) $product->id, $stockId);

                if (!$stock) {
                    DB::rollBack();
                    return response()->json([
                        'status'  => 422,
                        'message' => 'Pricing is unavailable for ' . $product->product_name . '.',
                    ], 422);
                }

                $unitPrice = $this->effectiveStockPrice($stock);
                $lineAmount = round($qty * $unitPrice, 2);

                $subtotal += $lineAmount;
                $totalQty += $qty;

                $resolvedItems[] = [
                    'product'     => $product,
                    'stock_id'    => $stock->id,
                    'quantity'    => $qty,
                    'unit_price'  => $unitPrice,
                    'line_amount' => $lineAmount,
                ];
            }

            $subtotal = round($subtotal, 2);

            // Get Courier shipping charge for internal reference in database
            $courierCharge = 350.00; // Default fallback
            $courierShipping = Shipping::where('type', 'Courier')->first();
            if ($courierShipping) {
                $courierCharge = (float) $courierShipping->amount;
            }

            // Calculate multi-buy discount from admin configurations
            $multiBuyDiscount = Configuration::calculateMultiBuyDiscount($subtotal, $totalQty);

            // Amount after multi-buy discount before coupon
            $amountAfterMultiBuy = max(0.0, $subtotal - $multiBuyDiscount);

            // Validate and atomically redeem coupon if provided (single-use enforcement)
            $couponDiscount = 0.0;
            if ($request->filled('coupon_code')) {
                $rateKey = $this->couponRateLimitKey($request);
                if (RateLimiter::tooManyAttempts($rateKey, self::COUPON_MAX_ATTEMPTS)) {
                    DB::rollBack();
                    $retryAfter = max(1, RateLimiter::availableIn($rateKey));
                    return response()->json([
                        'status'       => 429,
                        'rate_limited' => true,
                        'retry_after'  => $retryAfter,
                        'message'      => 'Too many coupon attempts. Please try again in ' . $this->formatWaitTime($retryAfter) . '.',
                    ], 429);
                }

                $normalizedCode = Coupon::normalizeCode($request->input('coupon_code'));
                $coupon = Coupon::where('code', $normalizedCode)->lockForUpdate()->first();

                if (!$coupon) {
                    DB::rollBack();
                    RateLimiter::hit($rateKey, self::COUPON_DECAY_SECONDS);
                    return response()->json([
                        'status'  => 422,
                        'message' => 'Invalid coupon code. Please check and try again.',
                    ], 422);
                }

                $eligibilityError = $coupon->validateEligibility($subtotal);
                if ($eligibilityError !== null) {
                    DB::rollBack();
                    RateLimiter::hit($rateKey, self::COUPON_DECAY_SECONDS);
                    return response()->json([
                        'status'  => 422,
                        'message' => $eligibilityError,
                    ], 422);
                }

                $couponDiscount = $coupon->calculateDiscount($amountAfterMultiBuy);

                $redeemed = Coupon::where('id', $coupon->id)
                    ->where('is_used', 0)
                    ->where('is_active', 1)
                    ->update([
                        'is_used'           => 1,
                        'used_at'           => now(),
                        'used_order_number' => $orderNumber,
                        'updated_at'        => now(),
                    ]);

                if ($redeemed !== 1) {
                    DB::rollBack();
                    return response()->json([
                        'status'  => 422,
                        'message' => 'This coupon code has already been used and can only be redeemed once.',
                    ], 422);
                }
            }

            $totalAmount = max(0.0, round($amountAfterMultiBuy - $couponDiscount, 2));

            // Handle receipt image upload if payment is Bank Transfer
            $receiptImagePath = null;
            if ($request->payment_type === 'Online Transfer' && $request->hasFile('receipt_image')) {
                $file = $request->file('receipt_image');
                $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'jpg');
                $filename = 'receipt_' . Str::random(32) . '.' . $ext;
                $uploadDir = public_path('uploads/receipts');
                if (!file_exists($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }
                $file->move($uploadDir, $filename);
                $receiptImagePath = 'uploads/receipts/' . $filename;
            }

            // Save the actual courier charge for internal reference in database
            $shippingCost = $courierCharge;

            // Create Order Header
            $order = OrderHeader::create([
                'order_number'        => $orderNumber,
                'customer_name'       => $request->customer_name,
                'customer_email'      => $request->customer_email,
                'customer_address'    => $request->customer_address,
                'customer_city'       => $request->customer_city,
                'customer_pri_mobile' => $request->customer_pri_mobile,
                'customer_sec_mobile' => $request->customer_sec_mobile,
                'total_amount'        => $totalAmount,
                'discount'            => round($multiBuyDiscount + $couponDiscount, 2),
                'agent_id'            => $defaultAgentId,
                'courier_status'      => 'Pending',
                'payment_type'        => $request->payment_type ?? 'COD',
                'receipt_number'      => $request->payment_type === 'Online Transfer' ? $request->receipt_number : null,
                'receipt_image'       => $receiptImagePath,
                'shipping_type'       => $request->shipping_type ?: 'Courier',
                'shipping_cost'       => $shippingCost,
                'commission'          => 0, // Direct customer orders have 0 commission
                'upload'              => 0,
                'notify'              => 0,
            ]);

            // Create details and deduct stock using server-resolved pricing
            foreach ($resolvedItems as $entry) {
                $product = $entry['product'];
                $qty = $entry['quantity'];
                $stock = Stock::where('id', $entry['stock_id'])->lockForUpdate()->first();
                $costPrice = 0;

                if ($stock) {
                    $costPrice = $stock->cost_price;
                    if ($stock->quantity >= $qty) {
                        $stock->decrement('quantity', $qty);
                    } else {
                        // If requested quantity is more than available, set stock to 0 and log warning
                        Log::warning("Order {$orderNumber}: Stock quantity for product {$product->id} was {$stock->quantity}, but {$qty} was ordered. Setting stock to 0.");
                        $stock->quantity = 0;
                        $stock->save();
                    }
                }

                OrderDetails::create([
                    'order_number'  => $orderNumber,
                    'product_id'    => $product->id,
                    'stock_id'      => $stock ? $stock->id : null,
                    'product_name'  => $product->product_name,
                    'quantity'      => $qty,
                    'cost_price'    => $costPrice,
                    'selling_price' => $entry['unit_price'],
                    'amount'        => $entry['line_amount'],
                    'agent_id'      => $defaultAgentId,
                    'exchange'      => 0,
                ]);
            }

            DB::commit();

            // If customer is logged in and save_address is checked (or no address saved yet), update profile address
            if (auth()->check()) {
                $loggedInUser = auth()->user();
                $shouldSave = $request->boolean('save_address', true) || empty($loggedInUser->address);
                if ($shouldSave) {
                    $loggedInUser->update([
                        'address'    => $request->customer_address,
                        'city'       => $request->customer_city,
                        'pri_mobile' => $request->customer_pri_mobile,
                        'sec_mobile' => $request->customer_sec_mobile,
                    ]);
                }
            }

            // Send Order Placed Email if customer email is provided and not empty
            if (!empty($order->customer_email) && filter_var($order->customer_email, FILTER_VALIDATE_EMAIL)) {
                $order->load('details');
                EmailLog::sendAndLog(
                    EmailLog::TYPE_ORDER_PLACED,
                    $order->customer_email,
                    new \App\Mail\OrderPlacedMail($order, $multiBuyDiscount, $couponDiscount),
                    $orderNumber,
                    'Loku Kade - Your Order #' . $orderNumber . ' has been Placed!',
                    $order->tracking_number,
                    $order->courier_status
                );
            }

            return response()->json([
                'status'             => 200,
                'message'            => 'Order Placed Successfully',
                'order_number'       => $orderNumber,
                'total_amount'       => $totalAmount,
                'multi_buy_discount' => $multiBuyDiscount,
                'coupon_discount'    => $couponDiscount,
                'discount'           => round($multiBuyDiscount + $couponDiscount, 2),
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Failed to place online order: " . $e->getMessage() . "\n" . $e->getTraceAsString());
            return response()->json([
                'status' => 500,
                'message' => config('app.debug')
                    ? ('Failed to place order: ' . $e->getMessage())
                    : 'Failed to place order. Please try again or contact support.'
            ], 500);
        }
    }

    /**
     * Resolve the authoritative stock batch for a product during checkout.
     */
    private function resolveAuthoritativeStock(int $productId, ?int $stockId): ?Stock
    {
        if ($stockId) {
            $stock = Stock::where('id', $stockId)
                ->where('product_id', $productId)
                ->where('quantity', '>', 0)
                ->lockForUpdate()
                ->first();

            if ($stock) {
                return $stock;
            }
        }

        $positiveStocks = Stock::where('product_id', $productId)
            ->where('quantity', '>', 0)
            ->lockForUpdate()
            ->get();

        if ($positiveStocks->isNotEmpty()) {
            return $positiveStocks->sortBy(fn (Stock $s) => $this->effectiveStockPrice($s))->first();
        }

        if ($stockId) {
            $exact = Stock::where('id', $stockId)
                ->where('product_id', $productId)
                ->lockForUpdate()
                ->first();

            if ($exact) {
                return $exact;
            }
        }

        return Stock::where('product_id', $productId)
            ->lockForUpdate()
            ->latest()
            ->first();
    }

    /**
     * Compute effective unit selling price from DB stock fields after active product discount.
     */
    private function effectiveStockPrice(Stock $stock): float
    {
        $rawPrice = max(0.0, (float) $stock->selling_price);
        $discountAmt = ((int) ($stock->dis_status ?? 0) === 1 && (float) ($stock->discount ?? 0) > 0)
            ? min((float) $stock->discount, $rawPrice)
            : 0.0;

        return round(max(0.0, $rawPrice - $discountAmt), 2);
    }

    public function fetchCities()
    {
        try {
            $jsonData = file_get_contents('https://sri-lanka-cities-api.vercel.app/api/getAllCities');
            $data = json_decode($jsonData, true);

            if (isset($data['data'])) {
                $formatted = [];
                foreach ($data['data'] as $city) {
                    $formatted[] = [
                        'id' => $city['name'], // Value
                        'text' => $city['name'] . ' (' . $city['zipCode'] . ')' // Display Data
                    ];
                }
                return response()->json(['results' => $formatted]);
            }

            return response()->json(['results' => []]);
        } catch (\Exception $e) {
            return response()->json(['results' => []]);
        }
    }

    public function showTrackingPage($token)
    {
        $order = OrderHeader::where('secure_token', $token)->firstOrFail();
        $order->load('details');
        
        $shippingType = strtolower(trim($order->shipping_type ?? 'courier'));
        $isShippingAvailable = ($shippingType === 'courier' || !empty($order->tracking_number));

        $liveTracking = null;
        if ($isShippingAvailable && !empty($order->tracking_number)) {
            $liveTracking = \App\Services\LogisticsTrackingService::track($order->tracking_number);
        }
        
        return view('pages.public.orders.track', [
            'order' => $order,
            'isShippingAvailable' => $isShippingAvailable,
            'liveTracking' => $liveTracking
        ]);
    }

    public function showReviewPage($token)
    {
        $order = OrderHeader::where('secure_token', $token)->firstOrFail();
        $order->load('details');
        
        // Find existing reviews for this order
        $existingReviews = \App\Models\ProductReview::where('order_number', $order->order_number)
            ->get()
            ->keyBy('product_id');
            
        $isEditable = true;
        $editRestrictionMessage = '';
        
        if ($existingReviews->isNotEmpty()) {
            // Check the first review's created_at date
            $firstReview = $existingReviews->first();
            if (!$firstReview->created_at->isToday()) {
                $isEditable = false;
                $editRestrictionMessage = 'Reviews can only be edited on the day of submission.';
            }
        }
        
        return view('pages.public.orders.review', [
            'order' => $order,
            'existingReviews' => $existingReviews,
            'isEditable' => $isEditable,
            'editRestrictionMessage' => $editRestrictionMessage
        ]);
    }

    public function submitOrderReviews(Request $request, $token)
    {
        $order = OrderHeader::where('secure_token', $token)->firstOrFail();
        
        // Find existing reviews for this order
        $existingReviews = \App\Models\ProductReview::where('order_number', $order->order_number)->get();
        if ($existingReviews->isNotEmpty()) {
            $firstReview = $existingReviews->first();
            if (!$firstReview->created_at->isToday()) {
                return back()->with('error', 'Reviews can only be edited on the day of submission.');
            }
        }
        
        $request->validate([
            'ratings' => 'required|array',
            'ratings.*' => 'required|integer|min:1|max:5',
            'comments' => 'nullable|array',
            'comments.*' => 'nullable|string|max:1000'
        ]);
        
        $allowedProductIds = $order->details()
            ->pluck('product_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $savedCount = 0;
        foreach ($request->ratings as $productId => $rating) {
            $pid = (int) $productId;
            if (!in_array($pid, $allowedProductIds, true)) {
                continue;
            }

            $comment = isset($request->comments[$productId]) ? trim((string) $request->comments[$productId]) : null;
            
            \App\Models\ProductReview::updateOrCreate(
                [
                    'order_number' => $order->order_number,
                    'product_id' => $pid
                ],
                [
                    'customer_name' => $order->customer_name,
                    'rating' => $rating,
                    'comment' => $comment
                ]
            );
            $savedCount++;
        }

        if ($savedCount === 0) {
            return back()->with('error', 'No valid products from this order were selected for review.');
        }
        
        return back()->with('success', 'Thank you! Your reviews have been submitted successfully.');
    }

    /**
     * Cancel / delete a pending order by the authenticated client.
     */
    public function clientCancelOrder(Request $request, $order_number)
    {
        if (!auth()->check()) {
            return response()->json([
                'status' => 401,
                'message' => 'Please log in to cancel your order.'
            ], 401);
        }

        $user = auth()->user();

        $order = OrderHeader::where('order_number', $order_number)
            ->where(function ($q) use ($user) {
                $q->where('customer_email', $user->email)
                  ->orWhere('agent_id', $user->id);
            })
            ->first();

        if (!$order) {
            return response()->json([
                'status' => 404,
                'message' => 'Order not found or you do not have permission to cancel this order.'
            ], 404);
        }

        // Only allow cancellation if order status is pending
        $rawStatus = strtolower(trim($order->courier_status ?? 'pending'));
        if (!in_array($rawStatus, ['pending', ''])) {
            return response()->json([
                'status' => 400,
                'message' => 'This order has already been processed or dispatched and cannot be cancelled online. Please contact support via WhatsApp.'
            ], 400);
        }

        try {
            DB::beginTransaction();

            $order->load('details');

            // 1. Prepare detailed snapshot for emails before deletion
            $itemsSnapshot = [];
            foreach ($order->details as $detail) {
                $itemsSnapshot[] = [
                    'product_id' => $detail->product_id,
                    'product_name' => $detail->product_name,
                    'quantity' => (int) $detail->quantity,
                    'selling_price' => (float) $detail->selling_price,
                    'amount' => (float) $detail->amount,
                ];

                // 2. Restore stock inventory
                if (!empty($detail->stock_id)) {
                    $stock = Stock::find($detail->stock_id);
                    if ($stock) {
                        $stock->increment('quantity', (int) $detail->quantity);
                    }
                } else {
                    // Fallback to first stock row of this product
                    $stock = Stock::where('product_id', $detail->product_id)->first();
                    if ($stock) {
                        $stock->increment('quantity', (int) $detail->quantity);
                    }
                }
            }

            $orderDataSnapshot = [
                'order_number' => $order->order_number,
                'customer_name' => $order->customer_name ?: ($user->first_name . ' ' . $user->last_name),
                'customer_email' => $order->customer_email ?: $user->email,
                'customer_pri_mobile' => $order->customer_pri_mobile ?: $user->pri_mobile,
                'customer_sec_mobile' => $order->customer_sec_mobile ?: $user->sec_mobile,
                'customer_address' => $order->customer_address ?: $user->address,
                'customer_city' => $order->customer_city ?: $user->city,
                'total_amount' => (float) $order->total_amount,
                'items' => $itemsSnapshot,
                'deleted_at' => now()->format('Y-m-d H:i:s T'),
            ];

            // 3. Delete order details and order header records
            $order->details()->delete();
            $order->delete();

            DB::commit();

            // 4. Send Email Notification to Admin (info@lokukade.lk)
            EmailLog::sendAndLog(
                EmailLog::TYPE_ORDER_DELETED_ADMIN,
                'info@lokukade.lk',
                new \App\Mail\ClientOrderDeletedMail($orderDataSnapshot),
                $order_number
            );

            // 5. Send Confirmation Email to Customer
            if (!empty($orderDataSnapshot['customer_email']) && filter_var($orderDataSnapshot['customer_email'], FILTER_VALIDATE_EMAIL)) {
                EmailLog::sendAndLog(
                    EmailLog::TYPE_ORDER_CANCELLED_CUSTOMER,
                    $orderDataSnapshot['customer_email'],
                    new \App\Mail\CustomerOrderCancelledMail($orderDataSnapshot),
                    $order_number
                );
            }

            return response()->json([
                'status' => 200,
                'message' => "Order #{$order_number} has been cancelled successfully."
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Error while client cancelling order {$order_number}: " . $e->getMessage() . "\n" . $e->getTraceAsString());

            return response()->json([
                'status' => 500,
                'message' => 'An error occurred while cancelling your order. Please try again or contact WhatsApp support.'
            ], 500);
        }
    }
}
