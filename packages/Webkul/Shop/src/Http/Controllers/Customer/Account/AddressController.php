<?php

namespace Webkul\Shop\Http\Controllers\Customer\Account;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Event;
use Illuminate\View\View;
use Webkul\Customer\Contracts\CustomerAddress;
use Webkul\Customer\Repositories\CustomerAddressRepository;
use Webkul\Shop\Http\Controllers\Controller;
use Webkul\Shop\Http\Middleware\PreviewStorefrontPage;
use Webkul\Shop\Http\Requests\Customer\AddressRequest;

class AddressController extends Controller
{
    /**
     * Create a new controller instance.
     */
    public function __construct(protected CustomerAddressRepository $customerAddressRepository) {}

    /**
     * Display the authenticated customer's addresses or an isolated design preview.
     */
    public function index(): View
    {
        if (request()->attributes->get(PreviewStorefrontPage::class)) {
            return view('shop::customers.account.addresses.index', [
                'addresses' => collect([$this->previewAddress()]),
            ]);
        }

        return view('shop::customers.account.addresses.index')
            ->with('addresses', auth()->guard('customer')->user()->addresses);
    }

    /**
     * Render the empty addresses state only for an authorized appearance preview.
     */
    public function previewEmpty(): View
    {
        abort_unless(request()->attributes->get(PreviewStorefrontPage::class), 404);

        return view('shop::customers.account.addresses.index', [
            'addresses' => collect(),
        ]);
    }

    /**
     * Show the address creation form.
     */
    public function create(): View
    {
        return view('shop::customers.account.addresses.create');
    }

    /**
     * Create a new address for the authenticated customer.
     */
    public function store(AddressRequest $request): RedirectResponse
    {
        $customer = auth()->guard('customer')->user();

        Event::dispatch('customer.addresses.create.before');

        $data = array_merge(request()->only([
            'company_name',
            'first_name',
            'last_name',
            'vat_id',
            'address',
            'country',
            'state',
            'city',
            'postcode',
            'phone',
            'email',
            'default_address',
        ]), [
            'customer_id' => $customer->id,
            'address' => implode(PHP_EOL, array_filter($request->input('address'))),
        ]);

        if (! empty($data['default_address'])) {
            $this->customerAddressRepository->where('customer_id', $data['customer_id'])
                ->where('default_address', 1)
                ->update(['default_address' => 0]);
        }

        $customerAddress = $this->customerAddressRepository->create($data);

        Event::dispatch('customer.addresses.create.after', $customerAddress);

        session()->flash('success', trans('shop::app.customers.account.addresses.index.create-success'));

        return redirect()->route('shop.customers.account.addresses.index');
    }

    /**
     * Render the address edit screen with synthetic data for an authorized appearance preview.
     */
    public function previewEdit(): View
    {
        abort_unless(request()->attributes->get(PreviewStorefrontPage::class), 404);

        return view('shop::customers.account.addresses.edit', [
            'address' => $this->previewAddress(),
        ]);
    }

    /**
     * Show the edit form for an address owned by the authenticated customer.
     */
    public function edit(int $id): View
    {
        $address = $this->customerAddressRepository->findOneWhere([
            'id' => $id,
            'customer_id' => auth()->guard('customer')->id(),
        ]);

        if (! $address) {
            abort(404);
        }

        return view('shop::customers.account.addresses.edit')->with('address', $address);
    }

    /**
     * Update an existing address owned by the authenticated customer.
     */
    public function update(int $id, AddressRequest $request): RedirectResponse
    {
        $customer = auth()->guard('customer')->user();

        if (! $customer->addresses()->find($id)) {
            session()->flash('warning', trans('shop::app.customers.account.addresses.index.security-warning'));

            return redirect()->route('shop.customers.account.addresses.index');
        }

        Event::dispatch('customer.addresses.update.before', $id);

        $data = array_merge(request()->only([
            'company_name',
            'first_name',
            'last_name',
            'vat_id',
            'address',
            'country',
            'state',
            'city',
            'postcode',
            'phone',
            'email',
        ]), [
            'customer_id' => $customer->id,
            'address' => implode(PHP_EOL, array_filter($request->input('address'))),
        ]);

        $customerAddress = $this->customerAddressRepository->update($data, $id);

        Event::dispatch('customer.addresses.update.after', $customerAddress);

        session()->flash('success', trans('shop::app.customers.account.addresses.index.edit-success'));

        return redirect()->route('shop.customers.account.addresses.index');
    }

    /**
     * Mark an address owned by the authenticated customer as their default address.
     */
    public function makeDefault(int $id): RedirectResponse
    {
        $customer = auth()->guard('customer')->user();

        $defaultAddress = $customer->addresses()->where('default_address', 1)->first();

        $addressToSetDefault = $customer->addresses()->find($id);

        if (
            $defaultAddress
            && $defaultAddress->id !== $id
        ) {
            $defaultAddress->update(['default_address' => 0]);
        }

        if ($addressToSetDefault) {
            $addressToSetDefault->update(['default_address' => 1]);
        } else {
            session()->flash('success', trans('shop::app.customers.account.addresses.index.default-delete'));
        }

        return redirect()->back();
    }

    /**
     * Delete an address owned by the authenticated customer.
     */
    public function destroy(int $id): RedirectResponse
    {
        $address = $this->customerAddressRepository->findOneWhere([
            'id' => $id,
            'customer_id' => auth()->guard('customer')->user()->id,
        ]);

        if (! $address) {
            abort(404);
        }

        Event::dispatch('customer.addresses.delete.before', $id);

        $this->customerAddressRepository->delete($id);

        Event::dispatch('customer.addresses.delete.after', $id);

        session()->flash('success', trans('shop::app.customers.account.addresses.index.delete-success'));

        return redirect()->route('shop.customers.account.addresses.index');
    }

    /**
     * Build an unsaved sample address so previews never read buyer records.
     */
    protected function previewAddress(): CustomerAddress
    {
        $address = app(CustomerAddress::class);

        $address->forceFill([
            'id' => 0,
            'company_name' => core()->getCurrentChannel()->name,
            'first_name' => trans('shop::app.layouts.my-account'),
            'last_name' => '',
            'vat_id' => '',
            'address' => '18 de Julio 1000',
            'country' => config('app.default_country') ?: 'US',
            'state' => '',
            'city' => 'Montevideo',
            'postcode' => '11100',
            'phone' => '000000000',
            'email' => 'preview@example.test',
            'default_address' => true,
        ]);

        return $address;
    }
}
