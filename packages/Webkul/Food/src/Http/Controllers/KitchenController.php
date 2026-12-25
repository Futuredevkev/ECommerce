<?php

namespace Webkul\Food\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Webkul\Food\Fulfillment;
use Webkul\Food\Repositories\MealReservationRepository;

class KitchenController
{
    /**
     * Show the meals still to hand over by stage and slot, or only the board when the page refreshes it.
     */
    public function __invoke(Request $request, Fulfillment $fulfillment, MealReservationRepository $reservations): View|JsonResponse
    {
        $request->validate(['channel' => 'nullable|string|exists:channels,code']);

        $channel = $fulfillment->inventoryChannel();

        if (! $request->ajax()) {
            $channels = core()->getAllChannels()->filter(fn ($store) => $fulfillment->enabled($store->code) || $store->is($channel));

            return view('food::admin.kitchen', compact('channel', 'channels'));
        }

        $stages = $reservations->kitchen($channel->id)->groupBy('status');

        return new JsonResponse(['html' => view('food::admin.kitchen-board', compact('stages', 'channel'))->render()]);
    }
}
