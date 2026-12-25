<?php

namespace Webkul\Marketing\Mail;

use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Webkul\Core\Models\SubscribersList;
use Webkul\Marketing\Contracts\Campaign;

class NewsletterMail extends Mailable
{
    /**
     * Create a new message instance.
     *
     * @return void
     */
    public function __construct(
        public string $email,
        public Campaign $campaign
    ) {}

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            to: [
                new Address($this->email),
            ],
            subject: $this->campaign->subject,
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            htmlString: $this->campaign->email_template->content.$this->unsubscribeLink(),
        );
    }

    /**
     * The link that takes this address off the store's emails, or nothing when it has no subscription.
     */
    protected function unsubscribeLink(): string
    {
        $token = SubscribersList::where('email', $this->email)->where('channel_id', $this->campaign->channel_id)->value('token');

        return $token
            ? '<p style="margin-top:24px;text-align:center;font-size:12px"><a href="'.e(core()->getTrustedRoute('shop.subscription.destroy', $token)).'">'.e(trans('shop::app.emails.customers.subscribed.unsubscribe')).'</a></p>'
            : '';
    }
}
