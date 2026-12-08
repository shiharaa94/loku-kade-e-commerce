<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Loku Kade - Order #{{ $order->order_number }} Dispatched!</title>
    <style>
        @media only screen and (max-width: 600px) {
            .email-container { width: 100% !important; padding: 10px !important; }
            .details-table th, .details-table td { padding: 8px !important; font-size: 13px !important; }
        }
    </style>
</head>
<body style="font-family: 'Outfit', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background-color: #fff7ed; color: #1e293b; margin: 0; padding: 30px 10px; -webkit-font-smoothing: antialiased;">
    <table border="0" cellpadding="0" cellspacing="0" width="100%" style="max-width: 600px; margin: 0 auto; background-color: #ffffff; border-radius: 20px; box-shadow: 0 10px 30px rgba(225, 42, 26, 0.05); overflow: hidden; border: 1px solid #fed7aa;" class="email-container">
        <!-- Header Banner -->
        <tr>
            <td align="center" style="background: linear-gradient(135deg, #e12a1a 0%, #f97316 100%); padding: 35px 20px; text-align: center;">
                <h1 style="color: #ffffff; font-size: 28px; font-weight: 700; margin: 0; font-family: 'Space Grotesk', Arial, sans-serif; letter-spacing: -0.5px;">Loku Kade</h1>
                <p style="color: #ffe4e6; font-size: 14px; margin: 8px 0 0 0; font-weight: 600; text-transform: uppercase; letter-spacing: 1.5px;">Order Dispatched</p>
            </td>
        </tr>

        <!-- Main Body Content -->
        <tr>
            <td style="padding: 30px 25px;">
                <h2 style="font-size: 19px; font-weight: 700; color: #0f172a; margin-top: 0; margin-bottom: 10px; font-family: 'Space Grotesk', Arial, sans-serif;">Your Order is on the Way!</h2>
                <p style="font-size: 14.5px; line-height: 1.6; color: #475569; margin: 0 0 12px 0;">
                    Dear <strong>{{ $order->customer_name }}</strong>,<br>
                    Great news! Your Loku Kade order <strong>#{{ $order->order_number }}</strong> has been dispatched and handed over to our courier partner.
                </p>
                <p style="font-size: 14px; line-height: 1.6; color: #475569; margin: 0 0 20px 0;">
                    ඔබගේ <strong>#{{ $order->order_number }}</strong> දරණ ඇණවුම සාර්ථකව කුරියර් සේවාව වෙත භාර දී ඇත.
                </p>

                <!-- Dispatch & Tracking Info Badge -->
                <div style="background-color: #eff6ff; border: 1.5px dashed #93c5fd; border-radius: 12px; padding: 16px; margin-bottom: 24px; text-align: center;">
                    <span style="font-size: 12.5px; color: #1e40af; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; display: block; margin-bottom: 4px;">
                        {{ $courierProviderName }}
                    </span>
                    @if(!empty($order->tracking_number))
                        <span style="font-size: 13px; color: #475569; display: block; margin-bottom: 3px;">Tracking Number</span>
                        <strong style="font-size: 21px; color: #1d4ed8; font-family: Courier, monospace; letter-spacing: 1px;">{{ $order->tracking_number }}</strong>
                    @else
                        <strong style="font-size: 18px; color: #1d4ed8;">Dispatched</strong>
                    @endif
                    @if(!empty($order->dispatch_date))
                        <span style="font-size: 12.5px; color: #475569; display: block; margin-top: 6px;">
                            Dispatched Date: <strong>{{ \Carbon\Carbon::parse($order->dispatch_date)->format('M d, Y') }}</strong>
                        </span>
                    @endif
                </div>

                <!-- Action Buttons -->
                <table border="0" cellpadding="0" cellspacing="0" width="100%">
                    <tr>
                        <td align="center" style="padding: 0 0 24px 0;">
                            <a href="{{ $trackOrderUrl }}" target="_blank" style="background: linear-gradient(135deg, #e12a1a 0%, #f97316 100%); color: #ffffff; display: inline-block; padding: 14px 30px; font-size: 15px; font-weight: 700; text-decoration: none; border-radius: 12px; box-shadow: 0 8px 16px rgba(225, 42, 26, 0.25); font-family: 'Space Grotesk', Arial, sans-serif;">
                                Track Your Package
                            </a>
                            @if(!empty($directTrackingUrl))
                                <div style="margin-top: 10px;">
                                    <a href="{{ $directTrackingUrl }}" target="_blank" style="font-size: 13px; color: #1d4ed8; font-weight: 600; text-decoration: underline;">
                                        Track directly on {{ $courierProviderName }}
                                    </a>
                                </div>
                            @endif
                        </td>
                    </tr>
                </table>

                @if($order->details && $order->details->isNotEmpty())
                    <!-- Products Table -->
                    <h3 style="font-size: 16px; font-weight: 700; color: #0f172a; margin-top: 0; margin-bottom: 12px; border-bottom: 2px solid #fff7ed; padding-bottom: 6px; font-family: 'Space Grotesk', Arial, sans-serif;">Order Summary</h3>
                    <table border="0" cellpadding="0" cellspacing="0" width="100%" style="border-collapse: collapse; margin-bottom: 25px;" class="details-table">
                        <thead>
                            <tr style="background-color: #fff7ed;">
                                <th align="left" style="padding: 12px; font-size: 13px; font-weight: 700; color: #7c2d12; border-bottom: 2px solid #fed7aa;">Product Item</th>
                                <th align="center" style="padding: 12px; font-size: 13px; font-weight: 700; color: #7c2d12; border-bottom: 2px solid #fed7aa; width: 60px;">Qty</th>
                                <th align="right" style="padding: 12px; font-size: 13px; font-weight: 700; color: #7c2d12; border-bottom: 2px solid #fed7aa; width: 100px;">Price</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($order->details as $item)
                                <tr>
                                    <td style="padding: 12px; font-size: 14px; color: #1e293b; border-bottom: 1px solid #fff7ed; font-weight: 600;">{{ $item->product_name }}</td>
                                    <td align="center" style="padding: 12px; font-size: 14px; color: #475569; border-bottom: 1px solid #fff7ed;">{{ $item->quantity }}</td>
                                    <td align="right" style="padding: 12px; font-size: 14px; color: #1e293b; border-bottom: 1px solid #fff7ed; font-weight: 600;">Rs. {{ number_format($item->selling_price, 2) }}</td>
                                </tr>
                            @endforeach
                            <tr style="border-top: 1.5px solid #fed7aa;">
                                <td colspan="2" align="right" style="padding: 12px 12px 0; font-size: 15px; font-weight: 700; color: #0f172a;">Total Amount:</td>
                                <td align="right" style="padding: 12px 12px 0; font-size: 17px; font-weight: 800; color: #e12a1a;">Rs. {{ number_format($order->total_amount, 2) }}</td>
                            </tr>
                        </tbody>
                    </table>
                @endif

                <!-- Delivery Details Card -->
                <h3 style="font-size: 16px; font-weight: 700; color: #0f172a; margin-top: 0; margin-bottom: 12px; border-bottom: 2px solid #fff7ed; padding-bottom: 6px; font-family: 'Space Grotesk', Arial, sans-serif;">Delivery Details</h3>
                <table border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #fffaf5; border: 1px solid #fed7aa; border-radius: 12px; padding: 15px; margin-bottom: 20px;">
                    <tr>
                        <td style="font-size: 14px; line-height: 1.6; color: #475569;">
                            <strong style="color: #0f172a; display: block; margin-bottom: 4px;">{{ $order->customer_name }}</strong>
                            {{ $order->customer_address }},<br>
                            {{ $order->customer_city }}.<br>
                            <span style="display: block; margin-top: 8px; font-size: 13px;">
                                <strong style="color: #0f172a;">Mobile:</strong> {{ $order->customer_pri_mobile }}
                                @if($order->customer_sec_mobile) / {{ $order->customer_sec_mobile }} @endif
                            </span>
                            <span style="display: block; margin-top: 4px; font-size: 13px;">
                                <strong style="color: #0f172a;">Payment Mode:</strong> {{ $order->payment_type ?: 'Cash on Delivery (COD)' }}
                            </span>
                        </td>
                    </tr>
                </table>

                <!-- 7-Day Parcel Notice Box -->
                <div style="background-color: #fef2f2; border: 1.5px solid #fca5a5; border-radius: 12px; padding: 14px 18px; text-align: center;">
                    <span style="font-size: 14px; font-weight: 700; color: #b91c1c; display: block; line-height: 1.4;">
                        🔴 පාර්සලය ලැබීමට ප්‍රමාද වන්නේ නම් කරුණාකර අපව WhatsApp හරහා දැනුවත් කරන්න
                    </span>
                </div>
            </td>
        </tr>

        <!-- Footer Block -->
        <tr>
            <td align="center" style="background-color: #fff7ed; padding: 25px 20px; border-top: 1px solid #fed7aa; text-align: center;">
                <p style="font-size: 14px; margin: 0 0 10px 0; color: #475569; font-weight: 600;">Need assistance? We are here to help!</p>
                <table border="0" cellpadding="0" cellspacing="0" style="margin-bottom: 15px;">
                    <tr>
                        <td style="padding: 0 10px;">
                            <a href="https://wa.me/94706050500" target="_blank" style="color: #16a34a; font-size: 13px; font-weight: 700; text-decoration: none;">
                                💬 Message on WhatsApp (070 60 50 500)
                            </a>
                        </td>
                    </tr>
                </table>
                <p style="font-size: 12px; margin: 0; color: #94a3b8; font-family: 'Outfit', sans-serif;">
                    &copy; {{ date('Y') }} Loku Kade E-Commerce. All rights reserved.<br>
                    Polonnaruwa, Sri Lanka.
                </p>
            </td>
        </tr>
    </table>
</body>
</html>
