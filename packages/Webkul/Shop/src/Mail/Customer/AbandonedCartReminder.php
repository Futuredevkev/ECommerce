<?php

namespace Webkul\Shop\Mail\Customer;

use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Webkul\Checkout\Contracts\Cart;
use Webkul\Shop\Mail\Mailable;

class AbandonedCartReminder extends Mailable
{
    /**
     * Create a reminder of the products left in a cart.
     */
    public function __construct(public Cart $cart) {}

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            to: [new Address($this->cart->customer->email, $this->cart->customer->name)],
            subject: trans('shop::app.emails.customers.abandoned-cart.subject'),
        );
    }

    /**
     * Get the message content definition, with every link on the address of the cart's own store.
     */
    public function content(): Content
    {
        core()->setCurrentChannel($this->cart->channel);

        return new Content(
            view: 'shop::emails.customers.abandoned-cart',
            with: ['unsubscribeToken' => $this->cart->customer->subscription?->token],
        );
    }
}
