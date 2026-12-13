<?php

namespace Webkul\Shop\Mail\Customer;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Webkul\Theme\Sections\Brand;

class ResetPasswordNotification extends ResetPassword
{
    /**
     * Build the mail representation of the notification.
     *
     * @param  mixed  $notifiable
     * @return MailMessage
     */
    public function toMail($notifiable)
    {
        if (static::$toMailCallback) {
            return call_user_func(static::$toMailCallback, $notifiable, $this->token);
        }

        return (new MailMessage)
            ->from(core()->getSenderEmailDetails()['email'], core()->getSenderEmailDetails()['name'])
            ->subject(app(Brand::class)->mailSubject('customer_password_reset', trans('shop::app.emails.customers.forgot-password.subject'), $notifiable->channel))
            ->view('shop::emails.customers.forgot-password', [
                'userName' => $notifiable->name,
                'mailChannel' => $notifiable->channel,
                'token' => $this->token,
            ]);
    }
}
