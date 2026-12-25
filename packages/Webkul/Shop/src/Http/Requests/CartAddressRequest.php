<?php

namespace Webkul\Shop\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Webkul\Checkout\Facades\Cart;
use Webkul\Core\Rules\AddressLines;
use Webkul\Core\Rules\PhoneNumber;
use Webkul\Core\Rules\PostCode;
use Webkul\Core\Rules\StateBelongsToCountry;
use Webkul\Customer\Facades\AddressSettings;
use Webkul\Customer\Rules\AllowedCountry;
use Webkul\Customer\Rules\VatIdRule;
use Webkul\Shipping\Facades\Shipping;

class CartAddressRequest extends FormRequest
{
    /**
     * The validation rules gathered for the addresses the request carries.
     *
     * @var array
     */
    protected $rules = [];

    /**
     * Whether the shopper collects the order, so only their contact details are asked for.
     */
    protected bool $isPickup = false;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Take the store's address for an order the shopper collects, whatever address the request carries.
     */
    protected function prepareForValidation(): void
    {
        if (! is_array($this->input('billing'))) {
            return;
        }

        $this->isPickup = $this->boolean('pickup') && Shipping::offersPickup(Cart::getCart());

        $this->merge(['billing' => array_merge(
            $this->input('billing'),
            $this->isPickup ? Shipping::pickupAddress() + ['use_for_shipping' => true, 'company_name' => null, 'vat_id' => null, 'address_type' => null] : [],
            ['is_pickup' => $this->isPickup],
        )]);
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        if ($this->isPickup) {
            return [
                'billing.first_name' => ['required', 'max:255'],
                'billing.last_name' => ['required', 'max:255'],
                'billing.email' => ['required', 'max:255'],
                'billing.phone' => ['required', 'max:255', new PhoneNumber],
            ];
        }

        if ($this->has('billing')) {
            $this->mergeAddressRules('billing');
        }

        if (
            ! $this->input('billing.use_for_shipping')
            && Cart::getCart()?->haveStockableItems()
        ) {
            $this->mergeAddressRules('shipping');
        }

        return $this->rules;
    }

    /**
     * Merge new address rules.
     */
    private function mergeAddressRules(string $addressType): void
    {
        $this->mergeWithRules([
            "{$addressType}.company_name" => ['nullable', 'max:255'],
            "{$addressType}.first_name" => ['required', 'max:255'],
            "{$addressType}.last_name" => ['required', 'max:255'],
            "{$addressType}.email" => ['required', 'max:255'],
            "{$addressType}.address" => ['required', 'array', 'min:1', new AddressLines],
            "{$addressType}.city" => ['required', 'max:255'],
            "{$addressType}.country" => [AddressSettings::isCountryRequired() ? 'required' : 'nullable', new AllowedCountry],
            "{$addressType}.state" => [
                AddressSettings::isStateRequired() ? 'required' : 'nullable',
                'max:255',
                new StateBelongsToCountry($this->input("{$addressType}.country")),
            ],
            "{$addressType}.postcode" => AddressSettings::isPostCodeRequired() ? ['required', 'max:255', new PostCode] : ['max:255', new PostCode],
            "{$addressType}.phone" => ['required', 'max:255', new PhoneNumber],
        ]);

        if ($addressType == 'billing') {
            $this->mergeWithRules([
                "{$addressType}.vat_id" => ['max:255', (new VatIdRule)->setCountry($this->input('billing.country'))],
            ]);
        }
    }

    /**
     * Merge additional rules.
     */
    private function mergeWithRules(array $rules): void
    {
        $this->rules = array_merge($this->rules, $rules);
    }
}
