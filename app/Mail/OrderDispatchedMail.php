<?php

namespace App\Mail;

use App\Models\OrderHeader;
use App\Services\LogisticsTrackingService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderDispatchedMail extends Mailable
{
    use Queueable, SerializesModels;

    public OrderHeader $order;
    public string $courierProviderName;
    public ?string $directTrackingUrl;
    public string $trackOrderUrl;

    /**
     * Create a new message instance.
     */
    public function __construct(OrderHeader $order)
    {
        $this->order = $order;
        $this->trackOrderUrl = !empty($order->secure_token)
            ? url('/orders/track/' . $order->secure_token)
            : url('/shop');

        $provider = LogisticsTrackingService::detectProvider($order->tracking_number);
        if ($provider === 'dex') {
            $this->courierProviderName = 'Daraz Logistics (DEX)';
            $this->directTrackingUrl = 'https://logistics.dex.lk/tracking?references=' . urlencode((string) $order->tracking_number);
        } elseif ($provider === 'citypak') {
            $this->courierProviderName = 'Citypak by Advantis';
            $this->directTrackingUrl = LogisticsTrackingService::CITYPAK_URL . '?tracking_number=' . urlencode((string) $order->tracking_number);
        } else {
            $this->courierProviderName = 'Courier Delivery';
            $this->directTrackingUrl = null;
        }
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: self::formatSubject($this->order->order_number),
        );
    }

    /**
     * Format the standardized email subject line for dispatch notifications.
     */
    public static function formatSubject(string $orderNumber): string
    {
        return 'Loku Kade - Your Order #' . $orderNumber . ' has been Dispatched!';
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.order_dispatched',
        );
    }

    /**
     * Get the attachments for the message.
     */
    public function attachments(): array
    {
        return [];
    }
}
