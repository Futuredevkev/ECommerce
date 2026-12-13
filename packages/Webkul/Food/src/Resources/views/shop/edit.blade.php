<x-shop::layouts :has-feature="false" storefront-area="cart">
    <x-slot:title>{{ $item->name }}</x-slot>

    <form method="POST" action="{{ route('shop.checkout.food_modifiers.update', $item->id) }}" class="storefront-page-start mx-auto grid max-w-xl gap-5 px-4 pb-4">
        @csrf
        @method('PUT')

        <h1 class="font-dmserif text-2xl">{{ $item->name }}</h1>

        @error('food_choices')
            <p class="text-red-700" role="alert">{{ $message }}</p>
        @enderror

        @include('food::shop.choices', ['selected' => old('food_choices', $item->additional['food_choices'] ?? [])])

        <button type="submit" class="primary-button">{{ trans('shop::app.customers.account.addresses.edit.update-btn') }}</button>
    </form>
</x-shop::layouts>
