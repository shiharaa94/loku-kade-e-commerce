<?php

namespace App\Mail;

use App\Models\OrderHeader;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Schema;

class OrderDeliveredReviewMail extends Mailable
{
    use Queueable, SerializesModels;

    public $order;
    public string $reviewUrl;
    public string $trackOrderUrl;

    /**
     * Create a new message instance.
     */
    public function __construct(OrderHeader $order)
    {
        if (Schema::hasTable('order_details')) {
            $order->loadMissing('details');
        }

        $this->order = $order;
        $this->reviewUrl = !empty($order->secure_token)
            ? url('/orders/review/' . $order->secure_token)
            : url('/shop');
        $this->trackOrderUrl = !empty($order->secure_token)
            ? url('/orders/track/' . $order->secure_token)
            : url('/shop');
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
     * Format the standardized email subject line for delivery review invitations.
     */
    public static function formatSubject(string $orderNumber): string
    {
        return 'Loku Kade - Your Order #' . $orderNumber . ' has been Delivered! Share your feedback.';
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.order_delivered_review',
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
