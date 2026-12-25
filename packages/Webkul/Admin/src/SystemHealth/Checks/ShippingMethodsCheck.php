<?php

namespace Webkul\Admin\SystemHealth\Checks;

use Webkul\Core\Contracts\Channel;
use Webkul\Product\Repositories\ProductRepository;

class ShippingMethodsCheck extends ChannelSetupCheck
{
    /**
     * Create a new check instance.
     */
    public function __construct(protected ProductRepository $productRepository) {}

    /**
     * The translation key segment naming what this check looks after.
     */
    public function name(): string
    {
        return 'shipping';
    }

    /**
     * Whether the store sells anything that ships.
     */
    public function applies(): bool
    {
        return $this->productRepository->getModel()->newQuery()->whereNotIn('type', ['virtual', 'downloadable', 'booking'])->exists();
    }

    /**
     * Whether a channel offers no shipping method.
     */
    protected function missingIn(Channel $channel): bool
    {
        return ! $this->active('carriers', array_keys(config('carriers', [])), $channel);
    }
}
