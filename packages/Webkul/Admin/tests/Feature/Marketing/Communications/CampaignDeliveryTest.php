<?php

use Illuminate\Support\Facades\Mail;
use Webkul\Core\Models\Channel;
use Webkul\Core\Models\SubscribersList;
use Webkul\Customer\Models\Customer;
use Webkul\Customer\Models\CustomerGroup;
use Webkul\Marketing\Mail\NewsletterMail;
use Webkul\Marketing\Models\Campaign;
use Webkul\Marketing\Models\Event;
use Webkul\Marketing\Models\Template;

use function Pest\Laravel\artisan;
use function Pest\Laravel\get;

/**
 * Create a campaign of the current channel that goes out today to a customer group.
 */
function campaignFor(string $group): Campaign
{
    return Campaign::factory()->create([
        'marketing_template_id' => Template::factory()->create(['status' => 'active']),
        'marketing_event_id' => Event::factory()->create(['date' => now()->format('Y-m-d')]),
        'customer_group_id' => CustomerGroup::firstWhere('code', $group)->id,
    ]);
}

/**
 * Create a customer of the general group who accepts the emails of a channel.
 */
function newsletterCustomer(array $attributes = []): Customer
{
    $customer = Customer::factory()->create(array_merge([
        'customer_group_id' => CustomerGroup::firstWhere('code', 'general')->id,
        'subscribed_to_news_letter' => 1,
        'channel_id' => core()->getCurrentChannel()->id,
    ], $attributes));

    SubscribersList::factory()->create([
        'email' => $customer->email,
        'customer_id' => $customer->id,
        'channel_id' => $customer->channel_id,
        'is_subscribed' => 1,
        'token' => fake()->uuid(),
    ]);

    return $customer;
}

/**
 * The addresses a campaign was queued for.
 */
function campaignRecipients(Campaign $campaign): array
{
    Mail::fake();

    artisan('campaign:process');

    return Mail::queued(NewsletterMail::class, fn ($mail) => $mail->campaign->is($campaign))->pluck('email')->all();
}

// ============================================================================
// Recipients
// ============================================================================

it('should send a campaign to the subscribed customers of its channel', function () {
    $campaign = campaignFor('general');
    $customer = newsletterCustomer();
    $stranger = newsletterCustomer(['channel_id' => Channel::factory()->create()->id]);
    $refused = newsletterCustomer(['subscribed_to_news_letter' => 0]);

    expect(campaignRecipients($campaign))->toContain($customer->email)
        ->not->toContain($stranger->email)
        ->not->toContain($refused->email);
});

it('should not send a guest campaign to a visitor who unsubscribed', function () {
    $campaign = campaignFor('guest');
    $subscribed = SubscribersList::factory()->create(['customer_id' => null, 'is_subscribed' => 1]);
    $unsubscribed = SubscribersList::factory()->create(['customer_id' => null, 'is_subscribed' => 0]);

    expect(campaignRecipients($campaign))->toContain($subscribed->email)
        ->not->toContain($unsubscribed->email);
});

it('should stop sending campaigns to a customer who unsubscribed from an email', function () {
    $campaign = campaignFor('general');
    $customer = newsletterCustomer();

    get(route('shop.subscription.destroy', $customer->subscription->token))->assertRedirect();

    expect(campaignRecipients($campaign))->not->toContain($customer->email)
        ->and($customer->refresh()->subscribed_to_news_letter)->toBeFalse();
});

it('should skip a campaign whose event or customer group was deleted', function () {
    campaignFor('general')->update(['customer_group_id' => null]);
    campaignFor('general')->update(['marketing_event_id' => null]);

    $campaign = campaignFor('general');
    $customer = newsletterCustomer();

    expect(campaignRecipients($campaign))->toContain($customer->email);
});

it('should let the reader of a campaign unsubscribe from the email itself', function () {
    $campaign = campaignFor('general');
    $customer = newsletterCustomer();

    expect((new NewsletterMail($customer->email, $campaign))->render())
        ->toContain($campaign->email_template->content)
        ->toContain(route('shop.subscription.destroy', $customer->subscription->token, false))
        ->and((new NewsletterMail('nobody@example.com', $campaign))->render())
        ->not->toContain('/subscription/');
});
