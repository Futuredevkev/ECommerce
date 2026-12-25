@php
    $scope = [
        'code'    => $scopedTheme,
        'channel' => $scopedChannel->code,
        'locale'  => $scopedLocale->code,
    ];

    $canEdit = bouncer()->hasPermission('appearance.sections.edit');
@endphp

@if ($canEdit)
    @php
        $timezone = $scopedChannel->timezone ?: config('app.timezone');

        $localDate = fn ($date) => $date?->setTimezone($timezone)->locale(app()->getLocale())->isoFormat('LLL');
    @endphp

    <details
        class="box-shadow mb-4 rounded-lg bg-white px-4 py-3 text-gray-800 dark:bg-gray-900 dark:text-white"
        @if ($schedule || $errors->hasAny(['publish_at', 'restore_at'])) open @endif
    >
        <summary class="cursor-pointer font-semibold">@lang('admin::storefront.schedule')</summary>

        @if ($schedule)
            <div class="mt-3 flex flex-wrap items-center gap-3 text-sm">
                <p>
                    @if ($schedule->publish_at)
                        @lang('admin::storefront.schedule-publish'): <strong>{{ $localDate($schedule->publish_at) }}</strong>
                    @endif

                    @if ($schedule->restore_at)
                        @lang('admin::storefront.schedule-restore'): <strong>{{ $localDate($schedule->restore_at) }}</strong>
                    @endif

                    ({{ $timezone }})
                </p>

                <form method="POST" action="{{ route('admin.appearance.sections.cancel_schedule', $scope) }}">
                    @csrf
                    @method('DELETE')

                    <button type="submit" class="secondary-button">@lang('admin::storefront.schedule-cancel')</button>
                </form>
            </div>
        @else
            <form
                class="mt-3 flex flex-wrap items-end gap-3 text-sm"
                method="POST"
                action="{{ route('admin.appearance.sections.schedule', $scope) }}"
            >
                @csrf

                @foreach (['publish_at' => 'schedule-publish', 'restore_at' => 'schedule-restore'] as $field => $label)
                    <label class="grid gap-1">
                        @lang('admin::storefront.'.$label)

                        <input
                            type="datetime-local"
                            name="{{ $field }}"
                            value="{{ old($field) }}"
                            class="rounded border bg-white px-3 py-2 dark:border-gray-800 dark:bg-gray-900"
                            @required($field === 'publish_at')
                        />
                    </label>
                @endforeach

                <button type="submit" class="secondary-button" :disabled="! pendingCount || pendingDraft || savingDraft || isBusy">
                    @lang('admin::storefront.schedule')
                </button>
            </form>

            @foreach (['publish_at', 'restore_at'] as $field)
                @error($field)
                    <p class="mt-2 text-sm text-red-600" role="alert">{{ $message }}</p>
                @enderror
            @endforeach
        @endif

        <p class="mt-2 text-xs text-gray-600 dark:text-gray-300">@lang('admin::storefront.schedule-help', ['timezone' => $timezone])</p>
    </details>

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
