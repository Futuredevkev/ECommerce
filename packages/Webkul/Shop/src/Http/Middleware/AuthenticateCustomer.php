<?php

namespace Webkul\Shop\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class AuthenticateCustomer
{
    /**
     * Authenticate the active customer or allow an authorized read-only design preview.
     *
     * @param  Request  $request
     * @param  string|null  $guard
     * @return mixed
     */
    public function handle($request, Closure $next, $guard = 'customer', $preview = null)
    {
        if (
            $preview === 'appearance-preview'
            && $request->isMethod('GET')
            && $request->attributes->get(PreviewStorefrontPage::class) === true
        ) {
            return $next($request);
        }

        if (! auth()->guard($guard)->check()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => '',
                ], 401);
            }

            return redirect()->route('shop.customer.session.index');
        }

        $customer = auth()->guard($guard)->user();

        if (! $customer->status) {
            auth()->guard($guard)->logout();

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => trans('shop::app.customers.login-form.not-activated'),
                ], 401);
            }

            session()->flash('warning', trans('shop::app.customers.login-form.not-activated'));

            return redirect()->route('shop.customer.session.index');
        }

        $currentChannel = core()->getCurrentChannel();

        if (
            $customer->channel_id
            && $customer->channel_id != $currentChannel?->id
        ) {
            if (
                $customer->channel?->hostname
                && $customer->channel->hostname != $currentChannel?->hostname
            ) {
                return redirect(rtrim($customer->channel->hostname, '/').$request->getRequestUri());
            }

            auth()->guard($guard)->logout();

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => '',
                ], 401);
            }

            return redirect()->route('shop.customer.session.index');
        }

        return $next($request);
    }
}
