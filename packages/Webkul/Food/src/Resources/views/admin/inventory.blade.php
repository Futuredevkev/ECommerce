<section class="grid min-w-0 gap-4 text-gray-800 dark:text-white">
    <nav class="flex flex-wrap gap-2" aria-label="@lang('food::app.stock')">
        @foreach ($channels as $store)
            <a href="{{ route('admin.catalog.food_modifiers.index', ['stock' => 1, 'channel' => $store->code]) }}" aria-current="{{ $channel->id === $store->id ? 'page' : 'false' }}" class="{{ $channel->id === $store->id ? 'primary-button' : 'secondary-button' }}">{{ $store->name ?: $store->code }}</a>
        @endforeach
    </nav>
    <div class="flex flex-wrap gap-3">
        @foreach (['' => [trans('food::app.stock'), $summary->total], 'low' => [trans('food::app.low-stock').' (1–'.app(\Webkul\Food\Fulfillment::class)->lowStock($channel->code).')', $summary->low_count], 'empty' => [trans('food::app.no-stock'), $summary->empty_count]] as $state => [$title, $count])
            <a class="box-shadow flex grow items-center justify-between gap-4 rounded-lg border bg-white p-4 dark:bg-gray-900 {{ request('state', '') === $state ? 'border-blue-600' : 'border-gray-200 dark:border-gray-700' }}" href="{{ request()->fullUrlWithQuery(['state' => $state]) }}">{{ $title }} <strong class="text-xl">{{ $count }}</strong></a>
        @endforeach
        <button type="button" class="primary-button" @click="$refs.inventory.showModal()">+ @lang('food::app.ingredient')</button>
    </div>
    @foreach ($errors->all() as $message)
        <p role="alert">{{ $message }}</p>
    @endforeach
    @if ($summary->total)
        <x-admin::datagrid :src="request()->fullUrl()" :shimmer-columns="2">
            <template #body="{ available }">
                <div v-for="row in available.records" :key="row.id" class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 p-4 dark:border-gray-700">
                    <button type="button" class="text-start font-semibold underline" @click="$refs.inventoryForm.elements.id.value = row.id; $refs.inventoryForm.elements.name.value = row.name; $refs.inventoryForm.elements.previous.value = $refs.inventoryForm.elements.stock.value = row.stock; $refs.inventory.showModal()">@{{ row.name }}</button>
                    <form method="POST" class="flex flex-wrap items-center gap-2" action="{{ route('admin.catalog.food_modifiers.ingredients') }}">
                        @csrf
                        <input type="hidden" name="channel" value="{{ $channel->code }}" />
                        <input type="hidden" name="id" :value="row.id" />
                        <input type="hidden" name="name" :value="row.name" />
                        <input type="hidden" name="previous" :value="row.stock" />
                        <strong class="text-xs" :class="row.stock > {{ app(\Webkul\Food\Fulfillment::class)->lowStock($channel->code) }} ? 'text-green-800 dark:text-green-300' : 'text-red-800 dark:text-red-300'">@{{ row.stock > {{ app(\Webkul\Food\Fulfillment::class)->lowStock($channel->code) }} ? @js(trans('food::app.extra-available')) : row.stock > 0 ? @js(trans('food::app.low-stock')) : @js(trans('food::app.no-stock')) }}</strong>
                        <input class="w-24 rounded border p-2 dark:bg-gray-950" type="number" name="stock" min="0" max="1000000000" required :value="row.stock" :aria-label="row.name + ' · ' + @js(trans('food::app.ingredient-stock'))" />
                        <button class="secondary-button">@lang('admin::app.appearance.sections.edit.save-btn')</button>
                    </form>
                </div>
            </template>
        </x-admin::datagrid>
    @else
        <p class="rounded-lg bg-white p-6 dark:bg-gray-900">@lang('food::app.ingredient-stock') · @lang('food::app.add-extra')</p>
    @endif
    <dialog ref="inventory" aria-label="@lang('food::app.ingredient')" class="ms-auto me-0 h-full max-h-full w-96 max-w-full bg-white p-6 text-gray-900 backdrop:bg-black/50 dark:bg-gray-900 dark:text-white" @close="$refs.inventoryForm.reset(); $refs.inventoryForm.elements.id.value = ''; $refs.inventoryForm.elements.previous.value = ''">
        <form ref="inventoryForm" class="grid gap-5" method="POST" action="{{ route('admin.catalog.food_modifiers.ingredients') }}">
            @csrf
            <button type="button" class="secondary-button justify-self-end" aria-label="@lang('admin::app.command-palette.close')" @click="$refs.inventory.close()">×</button>
            <input type="hidden" name="channel" value="{{ $channel->code }}" />
            <input type="hidden" name="id" value="" />
            <input type="hidden" name="previous" value="" />
            <label class="grid gap-2">@lang('food::app.ingredient')<input class="rounded border p-2 dark:bg-gray-950" name="name" required maxlength="120" /></label>
            <label class="grid gap-2">@lang('food::app.ingredient-stock')<input class="rounded border p-2 dark:bg-gray-950" type="number" name="stock" min="0" max="1000000000" required /></label>
            <button class="primary-button">@lang('admin::app.appearance.sections.edit.save-btn')</button>
        </form>
    </dialog>
</section>
