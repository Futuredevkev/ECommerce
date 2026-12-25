<?php

namespace Webkul\CatalogRule\Helpers;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Webkul\CatalogRule\Contracts\CatalogRule;
use Webkul\CatalogRule\Repositories\CatalogRuleRepository;
use Webkul\Product\Contracts\Product;

class CatalogRuleIndex
{
    /**
     * Create a new helper instance.
     *
     * @return void
     */
    public function __construct(
        protected CatalogRuleRepository $catalogRuleRepository,
        protected CatalogRuleProduct $catalogRuleProductHelper,
        protected CatalogRuleProductPrice $catalogRuleProductPriceHelper
    ) {}

    /**
     * Rebuild every rule, keeping the promotions in force for shoppers until the new ones are complete.
     *
     * @return void
     */
    public function reIndexComplete()
    {
        try {
            DB::transaction(function () {
                $this->cleanProductIndices();

                foreach ($this->getCatalogRules() as $rule) {
                    $this->catalogRuleProductHelper->insertRuleProduct($rule);
                }

                $this->catalogRuleProductPriceHelper->indexRuleProductPrice(1000);
            });
        } catch (\Exception $e) {
            report($e);
        }
    }

    /**
     * Rebuild a rule, which leaves its products when it is disabled or out of dates, and reprice them all.
     *
     * @param  CatalogRule  $rule
     * @return void
     */
    public function reIndexRule($rule)
    {
        $startsFrom = $rule->starts_from ? Carbon::createFromTimeString($rule->starts_from.' 00:00:01') : null;

        $endsTill = $rule->ends_till ? Carbon::createFromTimeString($rule->ends_till.' 23:59:59') : null;

        $isInForce = $rule->status
            && (
                ! $startsFrom
                || $startsFrom <= Carbon::now()
            )
            && (
                ! $endsTill
                || $endsTill >= Carbon::now()
            );

        DB::transaction(function () use ($rule, $isInForce) {
            $this->cleanRuleIndices($rule);

            if ($isInForce) {
                $this->catalogRuleProductHelper->insertRuleProduct($rule);
            }

            $this->catalogRuleProductPriceHelper->indexRuleProductPrice(1000);
        });
    }

    /**
     * Work out again the promotional prices of the given products from the rules that still apply to them.
     */
    public function reIndexProductPrices(array $productIds): void
    {
        foreach (array_chunk($productIds, 1000) as $chunk) {
            DB::transaction(function () use ($chunk) {
                $this->catalogRuleProductPriceHelper->cleanProductPriceIndices($chunk);

                $this->catalogRuleProductPriceHelper->indexRuleProductPrice(1000, null, $chunk);
            });
        }
    }

    /**
     * Rebuild the rules of one product; one built from others with none of them yet has nothing to rebuild.
     *
     * @param  Product  $product
     * @return void
     */
    public function reIndexProduct($product)
    {
        try {
            if (! $product->getTypeInstance()->priceRuleCanBeApplied()) {
                return;
            }

            $productIds = $product->getTypeInstance()->isComposite()
                ? $product->getTypeInstance()->getChildrenIds()
                : [$product->id];

            if (! count($productIds)) {
                return;
            }

            DB::transaction(function () use ($product, $productIds) {
                $this->cleanProductIndices($productIds);

                foreach ($this->getCatalogRules() as $rule) {
                    $this->catalogRuleProductHelper->insertRuleProduct($rule, 1000, $product);
                }

                $this->catalogRuleProductPriceHelper->indexRuleProductPrice(1000, $product);
            });
        } catch (\Exception $e) {
            report($e);
        }
    }

    /**
     * Clean rule indices
     *
     * @param  CatalogRule  $rule
     * @return void
     */
    public function cleanRuleIndices($rule)
    {
        $this->catalogRuleProductHelper->cleanRuleIndices($rule);

        $this->catalogRuleProductPriceHelper->cleanProductPriceIndices();
    }

    /**
     * Clear the rules of the given products, or of every product when none is given.
     *
     * @param  array  $productIds
     * @return void
     */
    public function cleanProductIndices($productIds = [])
    {
        $this->catalogRuleProductHelper->cleanProductIndices($productIds);

        $this->catalogRuleProductPriceHelper->cleanProductPriceIndices($productIds);
    }

    /**
     * Returns catalog rules
     *
     * @return Collection
     */
    public function getCatalogRules()
    {
        $catalogRules = $this->catalogRuleRepository->scopeQuery(function ($query) {
            return $query->where(function ($query1) {
                $query1->where('catalog_rules.starts_from', '<=', Carbon::now()->format('Y-m-d'))
                    ->orWhereNull('catalog_rules.starts_from');
            })
                ->where(function ($query2) {
                    $query2->where('catalog_rules.ends_till', '>=', Carbon::now()->format('Y-m-d'))
                        ->orWhereNull('catalog_rules.ends_till');
                })
                ->orderBy('sort_order', 'asc');
        })->findWhere(['status' => 1]);

        return $catalogRules;
    }
}
