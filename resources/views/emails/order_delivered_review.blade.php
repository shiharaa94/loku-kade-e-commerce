<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Loku Kade - Order #{{ $order->order_number }} Delivered!</title>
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
                <p style="color: #ffe4e6; font-size: 14px; margin: 8px 0 0 0; font-weight: 600; text-transform: uppercase; letter-spacing: 1.5px;">Order Delivered &bull; Share Your Review</p>
            </td>
        </tr>

        <!-- Main Body Content -->
        <tr>
            <td style="padding: 30px 25px;">
                <h2 style="font-size: 19px; font-weight: 700; color: #0f172a; margin-top: 0; margin-bottom: 10px; font-family: 'Space Grotesk', Arial, sans-serif;">Your Order Has Been Delivered!</h2>
                <p style="font-size: 14.5px; line-height: 1.6; color: #475569; margin: 0 0 12px 0;">
                    Dear <strong>{{ $order->customer_name }}</strong>,<br>
                    Your order <strong>#{{ $order->order_number }}</strong> has been successfully delivered! We hope you love your new purchase. Please take a moment to rate and review your items — your feedback is super valuable to us and other shoppers.
                </p>
                <p style="font-size: 14px; line-height: 1.6; color: #475569; margin: 0 0 22px 0;">
                    ඔබගේ <strong>#{{ $order->order_number }}</strong> දරණ ඇණවුම සාර්ථකව ඔබ වෙත ලැබී ඇත! ඔබ මිලදී ගත් භාණ්ඩය පිළිබඳ ඔබගේ අදහස් සහ තරු ලකුණු (Rating &amp; Review) පහත බොත්තම ඔස්සේ ලබා දෙන්න.
                </p>

                <!-- Delivered Order Badge -->
                <div style="background-color: #f0fdf4; border: 1.5px dashed #86efac; border-radius: 12px; padding: 16px; margin-bottom: 24px; text-align: center;">
                    <span style="font-size: 12.5px; color: #166534; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; display: block; margin-bottom: 4px;">
                        Delivered Successfully &check;
                    </span>
                    <strong style="font-size: 21px; color: #15803d; font-family: Courier, monospace; letter-spacing: 1px;">{{ $order->order_number }}</strong>
                    @if(!empty($order->tracking_number))
                        <span style="font-size: 12.5px; color: #475569; display: block; margin-top: 6px;">
                            Tracking Number: <strong>{{ $order->tracking_number }}</strong>
                        </span>
                    @endif
                </div>

                <!-- Action Buttons -->
                <table border="0" cellpadding="0" cellspacing="0" width="100%">
                    <tr>
                        <td align="center" style="padding: 0 0 24px 0;">
                            <a href="{{ $reviewUrl }}" target="_blank" style="background: linear-gradient(135deg, #e12a1a 0%, #f97316 100%); color: #ffffff; display: inline-block; padding: 14px 30px; font-size: 15px; font-weight: 700; text-decoration: none; border-radius: 12px; box-shadow: 0 8px 16px rgba(225, 42, 26, 0.25); font-family: 'Space Grotesk', Arial, sans-serif;">
                                Submit Product Reviews &starf;
                            </a>
                            <div style="margin-top: 10px;">
                                <a href="{{ $trackOrderUrl }}" target="_blank" style="font-size: 13px; color: #ea580c; font-weight: 600; text-decoration: underline;">
                                    View Order Details (ඇණවුම් විස්තර බලන්න)
                                </a>
                            </div>
                        </td>
                    </tr>
                </table>

                @if($order->relationLoaded('details') && $order->details && $order->details->isNotEmpty())
                    <!-- Products Table -->
                    <h3 style="font-size: 16px; font-weight: 700; color: #0f172a; margin-top: 0; margin-bottom: 12px; border-bottom: 2px solid #fff7ed; padding-bottom: 6px; font-family: 'Space Grotesk', Arial, sans-serif;">Items in Your Order</h3>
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
                                <td colspan="2" align="right" style="padding: 12px 12px 0; font-size: 15px; font-weight: 700; color: #0f172a;">Total Paid:</td>
                                <td align="right" style="padding: 12px 12px 0; font-size: 17px; font-weight: 800; color: #e12a1a;">Rs. {{ number_format($order->total_amount, 2) }}</td>
                            </tr>
                        </tbody>
                    </table>
                @endif

                <!-- Review Edit Notice Box -->
                <div style="background-color: #fef2f2; border: 1.5px solid #fca5a5; border-radius: 12px; padding: 14px 18px; text-align: center; margin-bottom: 18px;">
                    <span style="font-size: 13.5px; font-weight: 700; color: #b91c1c; display: block; line-height: 1.5;">
                        🔴 සැලකිය යුතුයි: ඔබ ලබාදෙන Review එක වෙනස් (Edit) කළ හැක්කේ එය ඉදිරිපත් කරන දිනය තුළ පමණි.
                    </span>
                    <span style="font-size: 12px; color: #7f1d1d; display: block; margin-top: 3px;">
                        Please note: You can edit your submitted review only on the day of submission.
                    </span>
                </div>

                <!-- WhatsApp Community & Channel Links Card -->
                <table border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color: #f8fafc; border: 1.5px solid #e2e8f0; border-radius: 14px; padding: 18px; text-align: center;">
                    <tr>
                        <td align="center">
                            <p style="font-size: 14px; font-weight: 700; color: #334155; margin: 0 0 6px 0;">
                                අපගේ සියලුම භාණ්ඩ හා මිල ගණන් 👇
                            </p>
                            <a href="https://www.lokukade.lk" target="_blank" style="font-size: 16px; font-weight: 800; color: #e12a1a; text-decoration: none; display: inline-block; margin-bottom: 16px;">
                                🌐 www.lokukade.lk
                            </a>

                            <div style="margin-bottom: 10px;">
                                <a href="https://chat.whatsapp.com/CJCovpx4T48KDnooTN2oB2" target="_blank" style="background-color: #25d366; color: #ffffff; display: inline-block; width: 85%; padding: 10px 14px; border-radius: 10px; font-size: 13.5px; font-weight: 700; text-decoration: none; box-shadow: 0 3px 8px rgba(37,211,102,0.2);">
                                    👥 Join Our WhatsApp Community
                                </a>
                            </div>

                            <div>
                                <a href="https://whatsapp.com/channel/0029Vb80LU44dTnE13ErDb3Y" target="_blank" style="background-color: #075e54; color: #ffffff; display: inline-block; width: 85%; padding: 10px 14px; border-radius: 10px; font-size: 13.5px; font-weight: 700; text-decoration: none; box-shadow: 0 3px 8px rgba(7,94,84,0.2);">
                                    📢 Follow Loku Kade Channel on WhatsApp
                                </a>
                            </div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>

        <!-- Footer Block -->
        <tr>
            <td align="center" style="background-color: #fff7ed; padding: 25px 20px; border-top: 1px solid #fed7aa; text-align: center;">
                <p style="font-size: 14px; margin: 0 0 10px 0; color: #475569; font-weight: 600;">Need assistance? We are here to help! (උදව්වක් අවශ්‍ය නම් අපව අමතන්න)</p>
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
