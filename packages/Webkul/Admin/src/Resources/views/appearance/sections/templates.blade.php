@php
    $scope = [
        'code'    => $scopedTheme,
        'channel' => $scopedChannel->code,
        'locale'  => $scopedLocale->code,
    ];

    $canEdit = bouncer()->hasPermission('appearance.sections.edit');
    $canApply = $canEdit && bouncer()->hasPermission('appearance.sections.create');
@endphp

@if ($templates || $canEdit)
    <details class="box-shadow mb-4 rounded bg-white px-4 py-3 text-gray-800 dark:bg-gray-900 dark:text-white">
        <summary class="cursor-pointer font-semibold text-gray-800 dark:text-white">@lang('admin::storefront.templates')</summary>

        <p v-if="pendingCount" class="mt-3 text-sm text-gray-600 dark:text-gray-300">@lang('admin::storefront.pending')</p>

        @if ($templates)
            <p class="mt-3 text-sm text-gray-600 dark:text-gray-300">
                @lang('admin::storefront.impact')
                @lang('admin::storefront.interior-impact')
            </p>

            @foreach (collect($templates)->groupBy(fn ($design) => $design[0], preserveKeys: true) as $industry => $industryTemplates)
                <section class="mt-5">
                    <h2 class="mb-2 text-sm font-semibold text-gray-800 dark:text-white">{{ trans('admin::storefront.'.$industry) }}</h2>

                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($industryTemplates as $template => $design)
                            <div class="rounded border border-gray-200 p-3 dark:border-gray-800" data-template="{{ $template }}">
                                <h3 class="font-semibold text-gray-800 dark:text-white">{{ $template === 'almacen' ? 'Almacén' : ucfirst($template) }}</h3>

                                <div class="mt-2 flex flex-wrap items-center gap-2">
                                    <a
                                        class="secondary-button"
                                        href="{{ $previewUrl.'&'.http_build_query(['template' => $template]) }}"
                                        target="_blank"
                                        rel="noopener"
                                    >
                                        @lang('admin::storefront.preview')
                                    </a>

                                    <a
                                        class="secondary-button"
                                        href="{{ route('shop.search.index', [
                                            'design_preview' => '1',
                                            'template' => $template,
                                            \Webkul\Shop\Http\Middleware\PreviewChannel::PARAMETER => $scopedChannel->code,
                                            \Webkul\Shop\Http\Middleware\PreviewChannel::LOCALE_PARAMETER => $scopedLocale->code,
                                        ]) }}"
                                        target="_blank"
                                        rel="noopener"
                                    >
                                        @lang('admin::storefront.area-catalog')
                                    </a>

                                    @if ($canApply)
                                        <form
                                            method="POST"
                                            action="{{ route('admin.appearance.sections.apply_template', $scope) }}"
                                        >
                                            @csrf

                                            <input type="hidden" name="template" value="{{ $template }}" />

                                            <button type="submit" class="primary-button" :disabled="pendingCount > 0 || pendingDraft || savingDraft || isBusy">
                                                @lang('admin::storefront.apply')
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach
        @endif

        @if ($canApply)
            <form
                class="mt-3 flex flex-wrap items-center gap-3"
                method="POST"
                action="{{ route('admin.appearance.sections.apply_template', $scope) }}"
            >
                @csrf

                <input type="hidden" name="template" value="blank" />

                <label class="flex items-center gap-2 text-sm text-gray-800 dark:text-gray-200">
                    <input type="checkbox" name="confirmed" value="1" required />
                    @lang('admin::storefront.start-blank')
                </label>

                <button type="submit" class="secondary-button" :disabled="pendingCount > 0 || pendingDraft || savingDraft || isBusy">
                    @lang('admin::storefront.apply')
                </button>
            </form>
        @endif

        @if ($canEdit)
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
        @endif
    </details>
@endif
