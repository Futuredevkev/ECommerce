@php
    $channel = ($mailChannel ?? null) instanceof \Webkul\Core\Contracts\Channel ? $mailChannel : core()->getCurrentChannel();
    $brand = app(\Webkul\Theme\Sections\Brand::class);
    $options = $mailPreviewOptions ?? $brand->publishedOptionsFor($channel, app()->getLocale());
    $palette = $options['mail_brand'] === '1' ? $brand->palette($options) : null;
    $copy = $options['mail_templates'][$mailTemplate ?? ''] ?? [];
    $intro = ($copy['intro'] ?? '') ?: $options['mail_intro'];
    $signature = ($copy['signature'] ?? '') ?: $options['mail_signature'];
    $accent = $palette[0] ?? null;
    $background = $palette[1] ?? null;
@endphp

<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml">
    <head>
        <meta name="viewport" content="width=device-width, initial-scale=1.0" />
        <meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />

        <link
            rel="preconnect"
            href="https://fonts.googleapis.com"
            crossorigin
        />

        <link
            rel="preconnect"
            href="https://fonts.gstatic.com"
            crossorigin
        />

        <link
            href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@400;500;600;700;800&family=DM+Serif+Display&display=swap"
            rel="stylesheet"
        />
    </head>

    <body style="font-family: inter;">
        <div style="max-width: 640px; margin-left: auto; margin-right: auto;">
            <div style="padding: 30px;">
                <!-- Email Header -->
                <div
                    @style([
                        'margin-bottom: 65px',
                        'border-top: 4px solid '.$accent => $accent !== null,
                        'background-color: '.$background => $background !== null,
                        'padding: 16px' => $background !== null,
                    ])
                >
                    <a href="{{ core()->getTrustedRoute('shop.home.index') }}">
                        @if ($logo = $channel->logo_url ?: ($options['mail_brand'] === '1' ? bagisto_theme_storage()->url($options['logo'] ?? null) : null))
                            <img
                                src="{{ url($logo) }}"
                                alt="{{ $channel->logo_alt ?: ($options['mail_brand'] === '1' && filled($options['logo'] ?? null) ? ($channel->name ?: config('app.name')) : config('app.name')) }}"
                                style="height: 40px; width: 110px;"
                            />
                        @else
                            <img
                                src="{{ bagisto_asset('images/logo.svg', 'shop') }}"
                                alt="{{ config('app.name') }}"
                                width="131"
                                height="29"
                                style="width: 156px;height: 40px;"
                            />
                        @endif
                    </a>
                </div>

                <!-- Email Content -->
                @if ($intro !== '')
                    <p style="font-size: 16px;color: #202B3C;line-height: 24px;overflow-wrap: anywhere;">
                        {{ $intro }}
                    </p>
                @endif

                {{ $slot }}

                @if ($signature !== '')
                    <p style="font-size: 16px;color: #202B3C;line-height: 24px;overflow-wrap: anywhere;">
                        {{ $signature }}
                    </p>
                @endif

                <!-- Email Footer -->
                <p style="font-size: 16px;color: #202B3C;line-height: 24px;">
                    @lang('shop::app.emails.thanks', [
                        'link' => 'mailto:' . core()->getContactEmailDetails()['email'],
                        'email' => core()->getContactEmailDetails()['email'],
                        'style' => 'color: #2969FF;'
                    ])
                </p>
            </div>
        </div>
    </body>
</html>
