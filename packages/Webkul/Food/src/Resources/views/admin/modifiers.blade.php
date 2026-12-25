<x-admin::layouts>
    <x-slot:title>{{ trans('food::app.modifiers') }}</x-slot>

    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-bold text-gray-800 dark:text-white">{{ trans('food::app.modifiers') }}</h1>
        <div class="flex flex-wrap gap-2">
            @if ($group)
                <form method="POST" action="{{ route('admin.catalog.food_modifiers.delete', $group->id) }}" ref="deleteGroupForm">
                    @csrf
                    @method('DELETE')

                    <button
                        type="button"
                        class="transparent-button text-red-600 hover:bg-gray-200 dark:text-red-400 dark:hover:bg-gray-800"
                        @click="$emitter.emit('open-confirm-modal', { agree: () => $refs.deleteGroupForm.submit() })"
                    >
                        @lang('admin::app.acl.delete')
                    </button>
                </form>
            @endif

            <a href="{{ route('admin.catalog.food_modifiers.index', ['channel' => $channel->code]) }}" @class(['secondary-button' => request()->boolean('stock'), 'primary-button' => ! request()->boolean('stock')])>@lang('food::app.shared')</a>
            <a href="{{ route('admin.catalog.food_modifiers.index', ['stock' => 1, 'channel' => $channel->code]) }}" @class(['primary-button' => request()->boolean('stock'), 'secondary-button' => ! request()->boolean('stock')])>@lang('food::app.stock') · {{ $summary->total }}</a>
        </div>
    </div>

    @unless (request()->boolean('stock'))
    <div class="grid items-start gap-5 lg:grid-cols-[16rem_minmax(0,1fr)]">
        <aside class="box-shadow rounded bg-white p-4 text-gray-800 dark:bg-gray-900 dark:text-white">
            <h2 class="font-semibold">@lang('food::app.shared')</h2>

            <a class="secondary-button my-3" href="{{ route('admin.catalog.food_modifiers.index', ['channel' => $channel->code]) }}">
                {{ trans('admin::app.acl.create') }}
            </a>

            <ul class="grid gap-2">
                @foreach ($library as $entry)
                    <li>
                        <a class="block rounded-lg bg-gray-50 px-3 py-3 text-sm font-medium hover:bg-blue-50 dark:bg-gray-800 dark:hover:bg-gray-700" href="{{ route('admin.catalog.food_modifiers.index', ['group' => $entry->id, 'channel' => $channel->code]) }}">
                            {{ $entry->name }}
                        </a>
                    </li>
                @endforeach
            </ul>

            {{ $library->appends(['channel' => $channel->code])->links() }}
        </aside>

        <form class="box-shadow grid gap-4 rounded bg-white p-5 text-gray-800 dark:bg-gray-900 dark:text-white" method="POST" action="{{ route('admin.catalog.food_modifiers.store') }}">
            @csrf

            @if ($group)
                <input type="hidden" name="group_id" value="{{ $group->id }}" />
            @endif

            @if ($errors->any())
                <ul class="grid gap-1 text-sm text-red-600" role="alert">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            @endif

            <label class="grid min-w-0 gap-1 text-xs font-medium text-gray-800 dark:text-gray-200">
                {{ trans('admin::app.appearance.sections.create.name') }}
                <input required maxlength="120" class="min-w-0 rounded border border-gray-200 p-2 text-sm text-gray-800 dark:border-gray-800 dark:bg-gray-950 dark:text-white" name="name" value="{{ old('name', $group?->name) }}" />
            </label>

            @if ($locales->isNotEmpty())
                <details class="text-sm">
                    <summary class="cursor-pointer font-medium">@lang('food::app.translations')</summary>

                    <p class="my-2 text-xs text-gray-600 dark:text-gray-300">@lang('food::app.translations-help')</p>

                    <div class="grid gap-3 sm:grid-cols-2">
                        @foreach ($locales as $locale)
                            <label class="grid min-w-0 gap-1 text-xs font-medium text-gray-800 dark:text-gray-200">
                                {{ $locale->name }}
                                <input type="text" maxlength="120" lang="{{ str_replace('_', '-', $locale->code) }}" dir="{{ $locale->direction }}" class="min-w-0 rounded border border-gray-200 p-2 text-sm text-gray-800 dark:border-gray-800 dark:bg-gray-950 dark:text-white" name="names[{{ $locale->code }}]" value="{{ old('names.'.$locale->code, $group?->names[$locale->code] ?? '') }}" />
                            </label>
                        @endforeach
                    </div>
                </details>
            @endif

            <div class="grid gap-4 sm:grid-cols-2">
                <label class="grid min-w-0 gap-1 text-xs font-medium text-gray-800 dark:text-gray-200">
                    {{ trans('food::app.minimum-extras') }}
                    <input type="number" required min="0" max="20" class="min-w-0 rounded border border-gray-200 p-2 text-sm text-gray-800 dark:border-gray-800 dark:bg-gray-950 dark:text-white" name="minimum" value="{{ old('minimum', $group?->minimum ?? 0) }}" />
                </label>

                <label class="grid min-w-0 gap-1 text-xs font-medium text-gray-800 dark:text-gray-200">
                    {{ trans('food::app.maximum-extras') }}
                    <input type="number" required min="1" max="20" class="min-w-0 rounded border border-gray-200 p-2 text-sm text-gray-800 dark:border-gray-800 dark:bg-gray-950 dark:text-white" name="maximum" value="{{ old('maximum', $group?->maximum ?? 1) }}" />
                </label>
            </div>

            <fieldset class="grid gap-2">
                <input type="hidden" name="selection" value="changes" />
                @include('food::admin.picker')
                <v-menu-picker kind="dishes" name="changes" assignment="{{ $group?->id }}" :changes="@js(old('changes', '{}'))" label="@lang('food::app.dishes')" :initial="[]" multiple></v-menu-picker>
            </fieldset>

            <v-menu-choices></v-menu-choices>
        </form>
    </div>

    @pushOnce('scripts')
        <script type="text/x-template" id="menu-choices">
            <div class="grid gap-3">
                <template v-for="row in rows" :key="row.index">
                    @include('food::admin.modifier-choice')
                </template>
                <div class="flex flex-wrap justify-between gap-2">
                    <button type="button" class="secondary-button" :disabled="rows.length >= 30" @click="rows.push({ index: rows.length, choice: {} })">@lang('food::app.add-extra')</button>
                    <button type="submit" class="primary-button">@lang('admin::app.appearance.sections.edit.save-btn')</button>
                </div>
            </div>
        </script>
        <script type="module">
            app.component('v-menu-choices', {
                template: '#menu-choices',
                data() {
                    return { rows: @js(array_values(old('choices', $group?->choices ?? [[]]))).map((choice, index) => ({ choice, index })) };
                },
            });
        </script>
    @endPushOnce
    @else
        @include('food::admin.inventory')
    @endunless
</x-admin::layouts>
