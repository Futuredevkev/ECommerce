<?php

namespace Webkul\Food\Mail;

use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Webkul\Food\Contracts\MealReservation;
use Webkul\Shop\Mail\Mailable;

class MealStatusNotification extends Mailable
{
    /**
     * Keep the stage being announced, which may have moved on by the time the queue sends the message.
     */
    public function __construct(public MealReservation $reservation, public string $status) {}

    /**
     * Address the message to whoever placed the order.
     */
    public function envelope(): Envelope
    {
        $order = $this->reservation->order;

        return new Envelope(
            to: [new Address($order->customer_email, $order->customer_full_name)],
            subject: '#'.$order->increment_id.' · '.trans('food::app.'.$this->status),
        );
    }

    /**
     * Show the stage with the link to follow the order.
     */
    public function content(): Content
    {
        return new Content(view: 'food::emails.meal-status');
    }
}
