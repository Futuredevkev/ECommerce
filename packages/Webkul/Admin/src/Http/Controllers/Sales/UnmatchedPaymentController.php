<?php

namespace Webkul\Admin\Http\Controllers\Sales;

use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use Webkul\Admin\DataGrids\Sales\UnmatchedPaymentDataGrid;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Sales\Models\UnmatchedPayment;
use Webkul\Sales\Repositories\UnmatchedPaymentRepository;

class UnmatchedPaymentController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(protected UnmatchedPaymentRepository $unmatchedPaymentRepository) {}

    /**
     * Display the payments no order holds.
     */
    public function index(): View|JsonResponse
    {
        if (request()->ajax()) {
            return datagrid(UnmatchedPaymentDataGrid::class)->process();
        }

        return view('admin::sales.unmatched-payments.index');
    }

    /**
     * Mark a payment as dealt with.
     */
    public function resolve(int $id): JsonResponse
    {
        $this->unmatchedPaymentRepository->findOrFail($id);

        $this->unmatchedPaymentRepository->update(['status' => UnmatchedPayment::STATUS_RESOLVED], $id);

        return new JsonResponse([
            'message' => trans('admin::app.sales.unmatched-payments.index.resolve-success'),
        ]);
    }
}
