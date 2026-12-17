<?php

namespace App\Mail;

use App\Models\OrderHeader;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderPlacedMail extends Mailable
{
    use Queueable, SerializesModels;

    public $order;
    public $multiBuyDiscount;
    public $couponDiscount;

    /**
     * Create a new message instance.
     */
    public function __construct(OrderHeader $order, ?float $multiBuyDiscount = null, ?float $couponDiscount = null)
    {
        $this->order = $order;
        $this->multiBuyDiscount = $multiBuyDiscount;
        $this->couponDiscount = $couponDiscount;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Loku Kade - Your Order #' . $this->order->order_number . ' has been Placed!',
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.order_placed',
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
