<?php

namespace Webkul\Theme\Sections;

use Webkul\Core\Contracts\Channel;
use Webkul\Theme\Repositories\SectionRepository;
use Webkul\Theme\SectionAppearance;
use Webkul\Theme\SectionSchema;
use Webkul\Theme\StorefrontTemplates;

class Brand extends SectionType
{
    /**
     * The localized subjects identifying customizable storefront notifications.
     */
    public const MAIL_TEMPLATES = [
        'order_created' => 'shop::app.emails.orders.created.subject',
        'order_canceled' => 'shop::app.emails.orders.canceled.subject',
        'order_commented' => 'shop::app.emails.orders.commented.subject',
        'order_invoiced' => 'shop::app.emails.orders.invoiced.subject',
        'order_shipped' => 'shop::app.emails.orders.shipped.subject',
        'order_refunded' => 'shop::app.emails.orders.refunded.subject',
        'invoice_reminder' => 'shop::app.emails.customers.reminder.subject',
        'customer_registration' => 'shop::app.emails.customers.registration.subject',
        'customer_verification' => 'shop::app.emails.customers.verification.subject',
        'customer_password_updated' => 'shop::app.emails.customers.update-password.subject',
        'customer_password_reset' => 'shop::app.emails.customers.forgot-password.subject',
        'admin_created_customer' => 'shop::app.emails.customers.registration.subject',
        'newsletter' => 'shop::app.emails.customers.subscribed.subject',
        'customer_note' => 'shop::app.emails.orders.commented.subject',
        'return_requested' => 'shop::app.rma.customer.create.heading',
        'return_status' => 'shop::app.rma.mail.status.title',
        'return_message' => 'shop::app.rma.mail.customer-conversation.subject',
        'privacy_request' => 'shop::app.emails.customers.gdpr.new-update-request',
        'privacy_status' => 'shop::app.emails.customers.gdpr.status-update.subject',
        'withdrawal_confirmed' => 'shop::app.eu-withdrawal.emails.confirmation.subject',
        'withdrawal_guest_link' => 'shop::app.eu-withdrawal.emails.guest-link.subject',
    ];

    /**
     * The brand variants and their accessible palette pairs.
     */
    public const PALETTES = [
        'terracotta' => ['#843721', '#fff7e8'],
        'olive' => ['#34401a', '#f4f6e8'],
        'ink' => ['#212124', '#fdf8ef'],
        'sand' => ['#594034', '#faf0e3'],
        'slate' => ['#222b3c', '#f4f7ff'],
        'cobalt' => ['#153c92', '#f4f7ff'],
        'forest' => ['#1e4834', '#fff9e9'],
        'plum' => ['#592852', '#fff1f5'],
    ];

    /**
     * The families Google Fonts serves, by the key the font fields store.
     */
    public const GOOGLE_FONTS = [
        'poppins' => 'Poppins',
        'dm-serif' => 'DM Serif Display',
    ];

    /**
     * Code the section is stored under.
     */
    protected string $code = 'brand';

    /**
     * Translation key of the name the editor shows.
     */
    protected ?string $title = 'admin::storefront.brand';

    /**
     * Keep a single brand section for the whole theme.
     */
    protected bool $singleton = true;

    /**
     * Keep the brand section out of the visual order.
     */
    protected bool $pinned = true;

    /**
     * Invalidate all storefront pages when the brand is published.
     */
    protected bool $layout = true;

    /**
     * Return the fields the shared section editor can draw.
     */
    public function getFields(): array
    {
        $bodyFont = SectionAppearance::fontField('font', 'font');
        $bodyFont['options']['serif'] = trans('admin::storefront.serif');

        return [
            ['key' => 'logo', 'type' => SectionSchema::IMAGE, 'label' => trans('admin::storefront.logo')],
            ['key' => 'favicon', 'type' => SectionSchema::IMAGE, 'label' => trans('admin::storefront.favicon')],
            $this->picker('palette', array_keys(self::PALETTES)),
            ['key' => 'primary', 'type' => SectionSchema::COLOR, 'label' => trans('admin::storefront.primary-color'), 'fallback' => '#060c3b'],
            ['key' => 'background', 'type' => SectionSchema::COLOR, 'label' => trans('admin::storefront.background-color'), 'fallback' => '#ffffff'],
            $bodyFont,
            SectionAppearance::fontField('heading_font', 'heading-font'),
            ['key' => 'body_font_file', 'type' => SectionSchema::FONT_FILE, 'label' => trans('admin::storefront.font')],
            ['key' => 'heading_font_file', 'type' => SectionSchema::FONT_FILE, 'label' => trans('admin::storefront.heading-font')],
            $this->picker('corners', ['default', 'square', 'rounded']),
            $this->picker('spacing', ['default', 'compact', 'roomy']),
            [
                'key' => 'mail_brand',
                'type' => SectionSchema::SELECT,
                'label' => trans('admin::app.configuration.index.email.title').' · '.trans('admin::storefront.palette'),
                'options' => ['0' => $this->label('no'), '1' => $this->label('yes')],
            ],
            [
                'key' => 'mail_intro',
                'type' => SectionSchema::TEXT,
                'label' => trans('admin::app.configuration.index.email.title').' · '.trans('admin::storefront.description'),
                'max' => 250,
            ],
            [
                'key' => 'mail_signature',
                'type' => SectionSchema::TEXT,
                'label' => trans('admin::app.configuration.index.email.title').' · '.trans('admin::app.configuration.index.sales.invoice-settings.pdf-print-outs.footer-text'),
                'max' => 180,
            ],
            $this->mailTemplatesField(),
            [
                'key' => 'invoice_brand',
                'type' => SectionSchema::SELECT,
                'label' => trans('admin::app.configuration.index.sales.invoice-settings.pdf-print-outs.title').' · '.trans('admin::storefront.palette'),
                'options' => ['0' => $this->label('no'), '1' => $this->label('yes')],
            ],
        ];
    }

    /**
     * Accept only uploaded media paths and supported token values.
     */
    public function sanitize(array $options): array
    {
        return [
            'design' => is_string($options['design'] ?? null) && isset(StorefrontTemplates::DESIGNS[$options['design']]) ? $options['design'] : '',
            'logo' => $this->uploadedImage($options['logo'] ?? null),
            'favicon' => $this->uploadedImage($options['favicon'] ?? null),
            'palette' => in_array($options['palette'] ?? null, array_keys(self::PALETTES), true) ? $options['palette'] : '',
            'primary' => SectionAppearance::color($options['primary'] ?? null),
            'background' => SectionAppearance::color($options['background'] ?? null),
            'font' => ($options['font'] ?? null) === 'serif' ? 'serif' : SectionAppearance::font($options['font'] ?? null),
            'heading_font' => SectionAppearance::font($options['heading_font'] ?? null),
            'body_font_file' => $this->fontFile($options['body_font_file'] ?? null),
            'heading_font_file' => $this->fontFile($options['heading_font_file'] ?? null),
            'corners' => in_array($options['corners'] ?? null, ['square', 'rounded'], true) ? $options['corners'] : 'default',
            'spacing' => in_array($options['spacing'] ?? null, ['compact', 'roomy'], true) ? $options['spacing'] : 'default',
            'mail_brand' => in_array($options['mail_brand'] ?? null, [1, '1', true], true) ? '1' : '0',
            'mail_intro' => $this->plainText($options['mail_intro'] ?? null, 250),
            'mail_signature' => $this->plainText($options['mail_signature'] ?? null, 180),
            'mail_templates' => $this->sanitizeMailTemplates($options['mail_templates'] ?? null),
            'invoice_brand' => in_array($options['invoice_brand'] ?? null, [1, '1', true], true) ? '1' : '0',
        ];
    }

    /**
     * Populate the editor defaults for brands saved before mail styling.
     */
    public function prepareForEditor(array $options): array
    {
        $options = $this->sanitize($options);
        $options['mail_templates'] += array_fill_keys(array_keys(self::MAIL_TEMPLATES), [
            'subject' => '', 'intro' => '', 'signature' => '',
        ]);

        return $options;
    }

    /**
     * Get the current brand once for the storefront layout and its children.
     */
    public function current(): array
    {
        $attributes = request()->attributes;

        if (! $attributes->has(self::class)) {
            $channel = core()->getCurrentChannel();
            $section = app(SectionRepository::class)->findOneOfType(
                $this->code,
                $channel->id,
                $channel->theme ?: config('themes.shop-default'),
                app()->getLocale(),
            );

            $options = $section ? $this->sanitize($section->options ?? []) : [];

            foreach (['body_font_file', 'heading_font_file'] as $key) {
                if (filled($options[$key] ?? null) && ! str_starts_with($options[$key], "themes/{$section->theme_code}/sections/{$section->id}/")) {
                    $options[$key] = '';
                }
            }

            $attributes->set(self::class, $options);
        }

        return $attributes->get(self::class);
    }

    /**
     * The Google Fonts families the storefront draws text with, so a store that chose others asks for none.
     */
    public function googleFonts(): array
    {
        if (app(SectionRepository::class)->isPreviewing()) {
            return array_values(self::GOOGLE_FONTS);
        }

        $brand = $this->current();

        $defaults = match ($brand['font'] ?? '') {
            'system' => ['', ''],
            'serif' => ['', 'dm-serif'],
            default => ['poppins', 'dm-serif'],
        };

        $chosen = [];

        foreach (['font' => 'body_font_file', 'heading_font' => 'heading_font_file'] as $key => $file) {
            $default = array_shift($defaults);

            if (blank($brand[$file] ?? null)) {
                $chosen[] = isset(SectionAppearance::FONTS[$brand[$key] ?? '']) ? $brand[$key] : $default;
            }
        }

        $content = $this->authoredContent();

        return collect(self::GOOGLE_FONTS)
            ->filter(fn ($family, $key) => in_array($key, $chosen, true)
                || str_contains($content, '"'.$key.'"')
                || str_contains($content, $family))
            ->values()
            ->all();
    }

    /**
     * Resolve the published logo or the fallback configured on the channel.
     */
    public function logo(): string
    {
        return bagisto_theme_storage()->url($this->current()['logo'] ?? null)
            ?? core()->getCurrentChannel()->logo_url
            ?? bagisto_asset('images/logo.svg');
    }

    /**
     * Identify the shop logo on both storefront and purchase screens.
     */
    public function logoAlt(): string
    {
        $channel = core()->getCurrentChannel();

        return $channel->logo_alt
            ?: (filled($this->current()['logo'] ?? null) ? $channel->name : config('app.name'));
    }

    /**
     * Resolve an optional custom palette over the existing theme defaults.
     */
    public function palette(array $brand): ?array
    {
        $preset = self::PALETTES[$brand['palette'] ?? ''] ?? null;

        if (! $preset && empty($brand['primary']) && empty($brand['background'])) {
            return null;
        }

        return [
            ($brand['primary'] ?? '') ?: ($preset[0] ?? '#060c3b'),
            ($brand['background'] ?? '') ?: ($preset[1] ?? '#ffffff'),
        ];
    }

    /**
     * Everything the merchant wrote for the current storefront, bar the brand itself, where a font may be named.
     */
    protected function authoredContent(): string
    {
        $channel = core()->getCurrentChannel();

        return app(SectionRepository::class)
            ->getRenderable($channel->id, $channel->theme ?: config('themes.shop-default'))
            ->where('type', '!=', $this->code)
            ->map(fn ($section) => json_encode($section->options))
            ->push(core()->getConfigData('general.content.custom_scripts.custom_css'))
            ->implode(' ');
    }

    /**
     * Resolve an enabled palette from the published brand for a transactional template.
     */
    public function publishedPaletteFor(Channel $channel, string $locale, string $setting): ?array
    {
        $options = $this->publishedOptionsFor($channel, $locale);

        return ($options[$setting] ?? null) === '1' ? $this->palette($options) : null;
    }

    /**
     * Read the live, localized brand for content sent outside the storefront.
     */
    public function publishedOptionsFor(Channel $channel, string $locale): array
    {
        $section = app(SectionRepository::class)->findPublishedOfType(
            $this->code,
            $channel->id,
            $channel->theme ?: config('themes.shop-default'),
        );

        return $this->sanitize($section?->translate($locale, true)?->options ?? []);
    }

    /**
     * Use the commercial subject for a supported message, or keep its generated original.
     */
    public function mailSubject(string $template, string $fallback, mixed $channel): string
    {
        $channel = $channel instanceof Channel ? $channel : core()->getCurrentChannel();
        $options = $this->publishedOptionsFor($channel, app()->getLocale());

        return ($options['mail_templates'][$template]['subject'] ?? '') ?: $fallback;
    }

    /**
     * Give the two messages with a shared native subject distinct names in the editor.
     */
    public static function mailTemplateLabel(string $template): string
    {
        return match ($template) {
            'admin_created_customer' => trans('admin::app.customers.customers.index.create.create-btn'),
            'customer_note' => trans('admin::app.customers.customers.view.notes.add-note'),
            default => trans(self::MAIL_TEMPLATES[$template]),
        };
    }

    /**
     * Group each notification's editable plain-text copy in the existing editor.
     */
    protected function mailTemplatesField(): array
    {
        return [
            'key' => 'mail_templates',
            'type' => SectionSchema::GROUP,
            'label' => trans('admin::app.marketing.communications.templates.email-template'),
            'fields' => collect(self::MAIL_TEMPLATES)->map(fn ($label, $key) => [
                'key' => $key,
                'type' => SectionSchema::GROUP,
                'label' => self::mailTemplateLabel($key),
                'fields' => [
                    ['key' => 'subject', 'type' => SectionSchema::TEXT, 'label' => trans('admin::app.marketing.communications.campaigns.create.subject'), 'max' => 150],
                    ['key' => 'intro', 'type' => SectionSchema::TEXT, 'label' => trans('admin::storefront.description'), 'max' => 250],
                    ['key' => 'signature', 'type' => SectionSchema::TEXT, 'label' => trans('admin::app.configuration.index.sales.invoice-settings.pdf-print-outs.footer-text'), 'max' => 180],
                ],
            ])->values()->all(),
        ];
    }

    /**
     * Accept plain text for the registered notification types only.
     */
    protected function sanitizeMailTemplates(mixed $templates): array
    {
        $templates = is_array($templates) ? $templates : [];

        return collect(array_intersect_key($templates, self::MAIL_TEMPLATES))
            ->filter(fn ($copy) => is_array($copy))
            ->map(fn ($copy) => [
                'subject' => $this->plainText($copy['subject'] ?? null, 150),
                'intro' => $this->plainText($copy['intro'] ?? null, 250),
                'signature' => $this->plainText($copy['signature'] ?? null, 180),
            ])
            ->filter(fn ($copy) => collect($copy)->contains(fn (string $text) => $text !== ''))
            ->all();
    }

    /**
     * Build a labelled selector from a set of allowed values.
     */
    protected function picker(string $key, array $values): array
    {
        return [
            'key' => $key,
            'type' => SectionSchema::SELECT,
            'label' => trans('admin::storefront.'.$key),
            'options' => collect($values)
                ->mapWithKeys(fn ($value) => [$value => trans('admin::storefront.'.$value)])
                ->all(),
        ];
    }

    /**
     * Keep a path from the section media uploader.
     */
    protected function fontFile(mixed $value): string
    {
        return is_string($value) && preg_match('~\Athemes/[a-zA-Z0-9_-]+/sections/[0-9]+/[a-zA-Z0-9]{40}\.woff2?\z~', $value)
            ? $value
            : '';
    }
}
