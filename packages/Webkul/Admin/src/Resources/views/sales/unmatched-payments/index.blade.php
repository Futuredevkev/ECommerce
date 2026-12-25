<x-admin::layouts>
    <x-slot:title>
        @lang('admin::app.sales.unmatched-payments.index.title')
    </x-slot>

    <div class="flex items-center justify-between gap-4 max-sm:flex-wrap">
        <div>
            <p class="text-xl font-bold text-gray-800 dark:text-white">
                @lang('admin::app.sales.unmatched-payments.index.title')
            </p>

            <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
                @lang('admin::app.sales.unmatched-payments.index.description')
            </p>
        </div>

        <x-admin::datagrid.export :src="route('admin.sales.unmatched_payments.index')" />
    </div>

    <x-admin::datagrid :src="route('admin.sales.unmatched_payments.index')" />
</x-admin::layouts>
