<?php

namespace Webkul\Attribute;

use Illuminate\Support\Collection;
use Webkul\Attribute\Repositories\AttributeFamilyRepository;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Core\Contracts\Channel;

class CatalogProfiles
{
    /**
     * Resolve the available industries from their registered product types.
     */
    public static function available(): array
    {
        return array_filter(config('catalog_profiles', []), fn ($profile) => config('product_types.'.$profile['type']));
    }

    /**
     * Resolve the ordered selection without trusting old or removed profile identifiers.
     */
    public static function selected(array $keys): array
    {
        $available = self::available();
        $profiles = [];

        foreach ($keys as $key) {
            if (isset($available[$key])) {
                $profiles['catalog_'.$key] = $available[$key] + ['name' => trans('admin::storefront.'.$key)];
            }
        }

        return $profiles;
    }

    /**
     * Provision shared family definitions without changing previously customized families.
     */
    public function provision(Channel $channel): void
    {
        app(AttributeFamilyRepository::class)->provisionProfiles(self::selected($channel->catalog_industries ?? []));
    }

    /**
     * Map each configured family to the suggested type for a new product.
     */
    public static function suggestions(Channel $channel, Collection $families): array
    {
        $families = $families->keyBy('code');
        $options = [];

        foreach (self::selected($channel->catalog_industries ?? []) as $code => $profile) {
            if ($family = $families->get($code)) {
                $options[] = ['id' => $family->id, 'name' => $profile['name'], 'type' => $profile['type']];
            }
        }

        return $options;
    }

    /**
     * Derive fallback filters from the actual families assigned to a channel or mixed category.
     */
    public static function filters(Channel $channel, ?int $categoryId): ?Collection
    {
        $profiles = self::selected($channel->catalog_industries ?? []);

        return $profiles
            ? app(AttributeRepository::class)->profileFilters(array_keys($profiles), $channel->id, $categoryId)
            : null;
    }
}
