<?php

namespace Webkul\Shop\Mail\Customer\RMA;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Webkul\RMA\Contracts\RMAMessage;
use Webkul\Theme\Sections\Brand;

class AdminToCustomerConversationNotification extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     */
    public function __construct(public RMAMessage $rmaMessage) {}

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(
                core()->getSenderEmailDetails()['email'],
                core()->getSenderEmailDetails()['name']
            ),
            to: [new Address(
                $this->rmaMessage->rma->order->customer->email,
                $this->rmaMessage->rma->order->customer->name
            )],
            subject: app(Brand::class)->mailSubject('return_message', trans('shop::app.rma.mail.customer-conversation.subject'), $this->rmaMessage->rma?->order?->channel),
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'shop::emails.customers.rma.conversation.message',
        );
    }
}
