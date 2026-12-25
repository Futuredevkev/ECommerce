<?php

namespace Webkul\CatalogRule\Listeners;

use Webkul\CatalogRule\Jobs\DeleteCatalogRuleIndex as DeleteCatalogRuleIndexJob;
use Webkul\CatalogRule\Jobs\UpdateCreateCatalogRuleIndex as UpdateCreateCatalogRuleIndexJob;
use Webkul\CatalogRule\Repositories\CatalogRuleProductRepository;

class CatalogRule
{
    /**
     * Create a new listener instance.
     *
     * @return void
     */
    public function __construct(protected CatalogRuleProductRepository $catalogRuleProductRepository) {}

    /**
     * Reindex a saved rule.
     *
     * @param  \Webkul\CatalogRule\Contracts\CatalogRule  $catalogRule
     * @return void
     */
    public function afterUpdateCreate($catalogRule)
    {
        UpdateCreateCatalogRuleIndexJob::dispatch($catalogRule);
    }

    /**
     * Reprice the products a rule applied to before it changes.
     *
     * @param  int  $catalogRuleId
     * @return void
     */
    public function beforeUpdate($catalogRuleId)
    {
        $this->releaseProducts($catalogRuleId);
    }

    /**
     * Reprice the products a rule applied to before it goes.
     *
     * @param  int  $catalogRuleId
     * @return void
     */
    public function beforeDelete($catalogRuleId)
    {
        $this->releaseProducts($catalogRuleId);
    }

    /**
     * Take the rule off its products and reprice them with the rules left.
     */
    protected function releaseProducts(int $catalogRuleId): void
    {
        $productIds = $this->catalogRuleProductRepository
            ->findWhere(['catalog_rule_id' => $catalogRuleId], ['product_id'])
            ->pluck('product_id')
            ->unique()
            ->values()
            ->all();

        $this->catalogRuleProductRepository->deleteWhere(['catalog_rule_id' => $catalogRuleId]);

        DeleteCatalogRuleIndexJob::dispatch($productIds);
    }
}
