<x-admin::layouts>
    <x-slot:title>{{ trans('food::app.modifiers') }}</x-slot>

    <div class="grid gap-5 lg:grid-cols-[18rem_1fr]">
        <aside class="box-shadow rounded bg-white p-4 text-gray-800 dark:bg-gray-900 dark:text-white">
            <h1 class="text-lg font-semibold text-gray-800 dark:text-white">{{ trans('food::app.modifiers') }}</h1>

            <a class="secondary-button my-3" href="{{ route('admin.catalog.food_modifiers.index') }}">
                {{ trans('admin::app.acl.create') }}
            </a>

            <ul class="grid gap-2">
                @foreach ($library as $entry)
                    <li>
                        <a class="text-blue-600 underline dark:text-blue-400" href="{{ route('admin.catalog.food_modifiers.index', ['group' => $entry->id]) }}">
                            {{ $entry->name }}
                        </a>
                    </li>
                @endforeach
            </ul>

            {{ $library->links() }}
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

            <label class="grid gap-1 text-xs font-medium text-gray-800 dark:text-gray-200">
                {{ trans('admin::app.appearance.sections.create.name') }}
                <input required maxlength="120" class="rounded border border-gray-200 p-2 text-sm text-gray-800 dark:border-gray-800 dark:bg-gray-950 dark:text-white" name="name" value="{{ old('name', $group?->name) }}" />
            </label>

            <div class="grid gap-4 sm:grid-cols-2">
                <label class="grid gap-1 text-xs font-medium text-gray-800 dark:text-gray-200">
                    {{ trans('food::app.minimum-extras') }}
                    <input type="number" required min="0" max="20" class="rounded border border-gray-200 p-2 text-sm text-gray-800 dark:border-gray-800 dark:bg-gray-950 dark:text-white" name="minimum" value="{{ old('minimum', $group?->minimum ?? 0) }}" />
                </label>

                <label class="grid gap-1 text-xs font-medium text-gray-800 dark:text-gray-200">
                    {{ trans('food::app.maximum-extras') }}
                    <input type="number" required min="1" max="20" class="rounded border border-gray-200 p-2 text-sm text-gray-800 dark:border-gray-800 dark:bg-gray-950 dark:text-white" name="maximum" value="{{ old('maximum', $group?->maximum ?? 1) }}" />
                </label>
            </div>

            <label class="grid gap-1 text-xs font-medium text-gray-800 dark:text-gray-200">
                {{ trans('food::app.dish-skus') }}
                <textarea maxlength="4000" class="rounded border border-gray-200 p-2 text-sm text-gray-800 dark:border-gray-800 dark:bg-gray-950 dark:text-white" name="skus" rows="3">{{ old('skus', $group?->products->pluck('sku')->implode("\n")) }}</textarea>
            </label>

            <div id="food-choice-list" class="grid gap-2">
                @foreach (old('choices', $group?->choices ?? [[]]) as $index => $choice)
                    @include('food::admin.modifier-choice')
                @endforeach
            </div>

            <template id="food-choice-template">
                @include('food::admin.modifier-choice', ['index' => 'new', 'choice' => []])
            </template>

            <div class="flex flex-wrap justify-between gap-2">
                <button type="button" class="secondary-button" id="food-choice-add">{{ trans('food::app.add-extra') }}</button>
                <button type="submit" class="primary-button">{{ trans('admin::app.catalog.products.edit.save-btn') }}</button>
            </div>
        </form>
    </div>

    <details class="box-shadow mt-4 rounded bg-white p-4 text-gray-800 dark:bg-gray-900 dark:text-white">
        <summary class="cursor-pointer font-semibold text-gray-800 dark:text-white">{{ trans('food::app.ingredient') }}</summary>

        <div class="mt-3 grid gap-2">
            @foreach ($ingredients->concat([null]) as $ingredient)
                <form method="POST" action="{{ route('admin.catalog.food_modifiers.ingredients') }}" class="flex flex-wrap items-end gap-3">
                    @csrf

                    @if ($ingredient)
                        <input type="hidden" name="id" value="{{ $ingredient->id }}" />
                    @endif

                    <label class="grid gap-1 text-xs font-medium text-gray-800 dark:text-gray-200">
                        {{ trans('food::app.ingredient') }}
                        <input name="name" maxlength="120" required class="rounded border border-gray-200 p-2 text-sm text-gray-800 dark:border-gray-800 dark:bg-gray-950 dark:text-white" value="{{ $ingredient?->name }}" />
                    </label>

                    <label class="grid gap-1 text-xs font-medium text-gray-800 dark:text-gray-200">
                        {{ trans('food::app.ingredient-stock') }}
                        <input name="stock" type="number" min="0" max="1000000000" required class="rounded border border-gray-200 p-2 text-sm text-gray-800 dark:border-gray-800 dark:bg-gray-950 dark:text-white" value="{{ $ingredient?->stock ?? 0 }}" />
                    </label>

                    <button type="submit" class="secondary-button">{{ trans($ingredient ? 'admin::app.acl.edit' : 'admin::app.acl.create') }}</button>
                </form>
            @endforeach
        </div>
    </details>

    @pushOnce('scripts')
        <script type="module">
            const list = document.getElementById('food-choice-list');
            const template = document.getElementById('food-choice-template');
            const add = document.getElementById('food-choice-add');
            let next = list.children.length;

            add.addEventListener('click', () => {
                const row = template.content.cloneNode(true);
                const fields = row.querySelectorAll('[name]');

                fields.forEach(field => field.name = field.name.replace('[new]', '[added' + next + ']'));
                next++;

                list.append(row);
                add.disabled = list.children.length >= 30;
                list.lastElementChild.querySelector('input[type="text"]').focus();
            });
        </script>
    @endPushOnce
</x-admin::layouts>
