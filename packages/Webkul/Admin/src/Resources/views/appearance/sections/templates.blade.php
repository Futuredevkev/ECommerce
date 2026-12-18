@php
    $scope = [
        'code'    => $scopedTheme,
        'channel' => $scopedChannel->code,
        'locale'  => $scopedLocale->code,
    ];

    $canEdit = bouncer()->hasPermission('appearance.sections.edit');
@endphp

@if ($canEdit)
    <details v-if="hasPreviousDesign" class="box-shadow mb-4 rounded-lg bg-white px-4 py-3 text-gray-800 dark:bg-gray-900 dark:text-white">
        <summary class="cursor-pointer font-semibold">@lang('admin::storefront.previous-design')</summary>
            <form
                v-if="hasPreviousDesign"
                class="mt-3 flex flex-wrap items-center gap-3"
                method="POST"
                action="{{ route('admin.appearance.sections.restore', $scope) }}"
            >
                @csrf

                <label class="flex items-center gap-2 text-sm text-gray-800 dark:text-gray-200">
                    <input type="checkbox" name="confirmed" value="1" required />
                    @lang('admin::storefront.confirm-restore')
                </label>

                <button type="submit" class="secondary-button" :disabled="pendingCount > 0 || pendingDraft || savingDraft || isBusy">
                    @lang('admin::storefront.restore')
                </button>
            </form>
    </details>
@endif
