<?php

namespace Webkul\Admin\DataGrids\Sales;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Webkul\DataGrid\DataGrid;
use Webkul\Sales\Models\UnmatchedPayment;

class UnmatchedPaymentDataGrid extends DataGrid
{
    /**
     * Prepare query builder.
     *
     * @return Builder
     */
    public function prepareQueryBuilder()
    {
        $queryBuilder = DB::table('unmatched_payments')
            ->leftJoin('orders', 'unmatched_payments.order_id', '=', 'orders.id')
            ->select(
                'unmatched_payments.id as id',
                'unmatched_payments.payment_method as payment_method',
                'unmatched_payments.transaction_id as transaction_id',
                'unmatched_payments.amount as amount',
                'unmatched_payments.currency as currency',
                'unmatched_payments.customer_email as customer_email',
                'unmatched_payments.order_id as linked_order_id',
                'unmatched_payments.status as status',
                'unmatched_payments.created_at as created_at',
                'orders.increment_id as order_id'
            );

        $this->addFilter('id', 'unmatched_payments.id');
        $this->addFilter('payment_method', 'unmatched_payments.payment_method');
        $this->addFilter('transaction_id', 'unmatched_payments.transaction_id');
        $this->addFilter('amount', 'unmatched_payments.amount');
        $this->addFilter('customer_email', 'unmatched_payments.customer_email');
        $this->addFilter('order_id', 'orders.increment_id');
        $this->addFilter('status', 'unmatched_payments.status');
        $this->addFilter('created_at', 'unmatched_payments.created_at');

        return $queryBuilder;
    }

    /**
     * Add columns.
     *
     * @return void
     */
    public function prepareColumns()
    {
        $this->addColumn([
            'index' => 'id',
            'label' => trans('admin::app.sales.transactions.index.datagrid.id'),
            'type' => 'integer',
            'sortable' => true,
        ]);

        $this->addColumn([
            'index' => 'payment_method',
            'label' => trans('admin::app.sales.transactions.index.create.payment-method'),
            'type' => 'string',
            'searchable' => true,
            'filterable' => true,
            'sortable' => true,
            'closure' => fn ($row) => e(core()->getConfigData('sales.payment_methods.'.$row->payment_method.'.title') ?: $row->payment_method),
        ]);

        $this->addColumn([
            'index' => 'transaction_id',
            'label' => trans('admin::app.sales.transactions.index.datagrid.transaction-id'),
            'type' => 'string',
            'searchable' => true,
            'filterable' => true,
            'sortable' => true,
            'closure' => fn ($row) => e($row->transaction_id),
        ]);

        $this->addColumn([
            'index' => 'amount',
            'label' => trans('admin::app.sales.transactions.index.datagrid.transaction-amount'),
            'type' => 'string',
            'filterable' => true,
            'sortable' => true,
            'closure' => fn ($row) => $row->amount === null ? '' : core()->formatPrice((float) $row->amount, $row->currency),
        ]);

        $this->addColumn([
            'index' => 'customer_email',
            'label' => trans('admin::app.sales.unmatched-payments.index.datagrid.customer-email'),
            'type' => 'string',
            'searchable' => true,
            'filterable' => true,
            'sortable' => true,
            'closure' => fn ($row) => e($row->customer_email),
        ]);

        $this->addColumn([
            'index' => 'order_id',
            'label' => trans('admin::app.sales.transactions.index.datagrid.order-id'),
            'type' => 'string',
            'searchable' => true,
            'filterable' => true,
            'sortable' => true,
            'closure' => fn ($row) => $row->order_id
                ? '<a href="'.route('admin.sales.orders.view', $row->linked_order_id).'" class="text-blue-600 hover:underline" target="_blank">#'.e($row->order_id).'</a>'
                : '',
        ]);

        $this->addColumn([
            'index' => 'status',
            'label' => trans('admin::app.sales.transactions.index.datagrid.status'),
            'type' => 'string',
            'filterable' => true,
            'filterable_type' => 'dropdown',
            'filterable_options' => [
                [
                    'label' => trans('admin::app.sales.transactions.index.datagrid.pending'),
                    'value' => UnmatchedPayment::STATUS_PENDING,
                ],
                [
                    'label' => trans('admin::app.sales.unmatched-payments.index.datagrid.resolved'),
                    'value' => UnmatchedPayment::STATUS_RESOLVED,
                ],
            ],
            'sortable' => true,
            'closure' => fn ($row) => $row->status === UnmatchedPayment::STATUS_RESOLVED
                ? '<p class="label-active">'.trans('admin::app.sales.unmatched-payments.index.datagrid.resolved').'</p>'
                : '<p class="label-pending">'.trans('admin::app.sales.transactions.index.datagrid.pending').'</p>',
        ]);

        $this->addColumn([
            'index' => 'created_at',
            'label' => trans('admin::app.sales.transactions.index.datagrid.transaction-date'),
            'type' => 'date',
            'filterable' => true,
            'filterable_type' => 'date_range',
            'sortable' => true,
        ]);
    }

    /**
     * Prepare actions.
     *
     * @return void
     */
    public function prepareActions()
    {
        if (bouncer()->hasPermission('sales.unmatched_payments.resolve')) {
            $this->addAction([
                'icon' => 'icon-done',
                'title' => trans('admin::app.sales.unmatched-payments.index.datagrid.resolve'),
                'method' => 'POST',
                'url' => fn ($row) => route('admin.sales.unmatched_payments.resolve', $row->id),
            ]);
        }
    }
}
