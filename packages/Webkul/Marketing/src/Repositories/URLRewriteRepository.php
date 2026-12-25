<?php

namespace Webkul\Marketing\Repositories;

use Illuminate\Support\Facades\Event;
use Webkul\Core\Eloquent\Repository;
use Webkul\Marketing\Contracts\URLRewrite;

class URLRewriteRepository extends Repository
{
    /**
     * The kinds of page that share their addresses.
     */
    protected const SHARED_ADDRESS_TYPES = ['category', 'product'];

    /**
     * The status code that tells search engines an address moved for good.
     */
    protected const PERMANENT_REDIRECT_CODE = 301;

    /**
     * Specify the model class name.
     */
    public function model(): string
    {
        return URLRewrite::class;
    }

    /**
     * Send the former address of a page, and every older one that led to it, to its new address, which from now
     * on opens the page itself.
     */
    public function moveAddress(string $entityType, string $from, string $to, string $locale): void
    {
        $entityTypes = in_array($entityType, self::SHARED_ADDRESS_TYPES)
            ? self::SHARED_ADDRESS_TYPES
            : [$entityType];

        $taken = $this->findWhere([
            ['entity_type', 'IN', $entityTypes],
            'request_path' => $to,
            'locale' => $locale,
        ]);

        foreach ($taken as $urlRewrite) {
            Event::dispatch('marketing.search_seo.url_rewrites.delete.before', $urlRewrite->id);

            $this->delete($urlRewrite->id);

            Event::dispatch('marketing.search_seo.url_rewrites.delete.after', $urlRewrite->id);
        }

        $older = $this->findWhere([
            ['entity_type', 'IN', $entityTypes],
            'target_path' => $from,
            'locale' => $locale,
        ]);

        foreach ($older as $urlRewrite) {
            Event::dispatch('marketing.search_seo.url_rewrites.update.before', $urlRewrite->id);

            $urlRewrite = $this->update(['target_path' => $to], $urlRewrite->id);

            Event::dispatch('marketing.search_seo.url_rewrites.update.after', $urlRewrite);
        }

        Event::dispatch('marketing.search_seo.url_rewrites.create.before');

        $urlRewrite = $this->create([
            'entity_type' => $entityType,
            'request_path' => $from,
            'target_path' => $to,
            'locale' => $locale,
            'redirect_type' => self::PERMANENT_REDIRECT_CODE,
        ]);

        Event::dispatch('marketing.search_seo.url_rewrites.create.after', $urlRewrite);
    }
}
