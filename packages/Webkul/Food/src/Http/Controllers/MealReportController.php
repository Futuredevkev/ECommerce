<?php

namespace Webkul\Food\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Webkul\Food\Fulfillment;
use Webkul\Food\MealReport;

class MealReportController
{
    /**
     * The most days one report covers.
     */
    protected const MOST_DAYS = 366;

    /**
     * Show the demand of a store's kitchen by time of day, dish and extra.
     */
    public function __invoke(Request $request, Fulfillment $fulfillment, MealReport $report): View
    {
        $request->validate([
            'channel' => 'nullable|string|exists:channels,code',
            'start' => 'nullable|date_format:Y-m-d',
            'end' => 'nullable|date_format:Y-m-d|after_or_equal:start',
        ]);

        $channel = $fulfillment->inventoryChannel();
        $today = CarbonImmutable::now($fulfillment->timezone($channel->code));
        $end = $request->input('end') ?: $today->toDateString();
        $start = $request->input('start') ?: CarbonImmutable::parse($end)->subDays(29)->toDateString();

        if (CarbonImmutable::parse($start)->diffInDays($end) >= self::MOST_DAYS) {
            throw ValidationException::withMessages(['start' => trans('validation.after', ['attribute' => 'start', 'date' => CarbonImmutable::parse($end)->subDays(self::MOST_DAYS)->toDateString()])]);
        }

        return view('food::admin.meal-report', compact('channel', 'start', 'end') + $report->between($channel, $start, $end));
    }
}
