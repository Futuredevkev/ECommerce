<?php

namespace Webkul\Food\DataGrids;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Webkul\DataGrid\DataGrid;
use Webkul\Food\Fulfillment;
use Webkul\Food\Repositories\IngredientRepository;

class IngredientDataGrid extends DataGrid
{
    /**
     * Restrict all counts, filters and pages to the chosen channel.
     */
    public function prepareQueryBuilder(): Builder
    {
        $ingredients = app(IngredientRepository::class);
        $channelId = app(Fulfillment::class)->inventoryChannel()->id;

        return DB::query()
            ->fromSub($ingredients->balances($channelId), 'balances')
            ->when(request('state') === 'low', fn ($query) => $query->whereBetween('stock', [1, $ingredients->lowStock($channelId)]))
            ->when(request('state') === 'empty', fn ($query) => $query->where('stock', 0));
    }

    /**
     * Enable server-side name search and portion filters.
     */
    public function prepareColumns(): void
    {
        $this->addColumn(['index' => 'name', 'label' => trans('food::app.ingredient'), 'type' => 'string', 'sortable' => true, 'searchable' => true, 'filterable' => true]);
        $this->addColumn(['index' => 'stock', 'label' => trans('food::app.ingredient-stock'), 'type' => 'integer', 'sortable' => true, 'filterable' => true]);
    }
}
