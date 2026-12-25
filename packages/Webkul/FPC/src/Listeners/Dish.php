<?php

namespace Webkul\FPC\Listeners;

use Webkul\FPC\Concerns\ForgetsPages;
use Webkul\Product\Repositories\ProductRepository;

class Dish
{
    use ForgetsPages;

    /**
     * Create a new listener instance.
     */
    public function __construct(protected ProductRepository $productRepository) {}

    /**
     * Drop the pages of the dishes whose extras ran out or came back, the only ones that show them.
     */
    public function afterAvailabilityUpdate(array $productIds): void
    {
        $this->forgetPages(
            $this->productRepository->findWhereIn('id', $productIds)
                ->map(fn ($product) => $product->url_key ? '/'.$product->url_key : null)
                ->all()
        );
    }
}
