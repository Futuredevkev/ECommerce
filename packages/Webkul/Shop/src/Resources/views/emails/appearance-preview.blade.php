@component('shop::emails.layout', compact('mailTemplate', 'mailPreviewOptions'))
    <div style="padding: 16px; background-color: #f4f4f5; color: #27272a;">
        <p>{{ trans('admin::storefront.preview') }} · {{ trans('admin::app.marketing.communications.templates.email-template') }}</p>
        <p><strong>{{ trans('admin::app.marketing.communications.campaigns.create.subject') }}</strong> · {{ $mailPreviewSubject }}</p>
        <p>{{ trans('shop::app.checkout.success.order-id-info', ['order_id' => '000000']) }}</p>
    </div>
@endcomponent
