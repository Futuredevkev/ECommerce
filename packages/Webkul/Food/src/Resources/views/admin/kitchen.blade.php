<x-admin::layouts>
    <x-slot:title>
        @lang('food::app.kitchen')
    </x-slot>

    <div class="flex flex-wrap items-center justify-between gap-4">
        <p class="text-xl font-bold text-gray-800 dark:text-white">
            @lang('food::app.kitchen')
        </p>

        <a href="{{ route('admin.sales.kitchen.report', ['channel' => $channel->code]) }}" class="secondary-button">@lang('food::app.meal-report')</a>

        @if ($channels->count() > 1)
            <nav class="flex flex-wrap gap-2" aria-label="@lang('food::app.kitchen')">
                @foreach ($channels as $store)
                    <a
                        href="{{ route('admin.sales.kitchen.index', ['channel' => $store->code]) }}"
                        aria-current="{{ $store->is($channel) ? 'page' : 'false' }}"
                        class="{{ $store->is($channel) ? 'primary-button' : 'secondary-button' }}"
                        v-pre
                    >{{ $store->name ?: $store->code }}</a>
                @endforeach
            </nav>
        @endif
    </div>

    <v-kitchen-board src="{{ route('admin.sales.kitchen.index', ['channel' => $channel->code]) }}"></v-kitchen-board>

    @pushOnce('scripts')
        <script
            type="text/x-template"
            id="v-kitchen-board-template"
        >
            <div
                class="mt-4"
                v-html="html"
            ></div>
        </script>

        <script type="module">
            app.component('v-kitchen-board', {
                template: '#v-kitchen-board-template',

                props: ['src'],

                data() {
                    return {
                        html: '',
                        timer: null,
                    };
                },

                mounted() {
                    this.refresh();

                    this.timer = setInterval(() => document.hidden || this.refresh(), 20000);
                },

                unmounted() {
                    clearInterval(this.timer);
                },

                methods: {
                    /**
                     * Load the board, keeping the last one on screen when the request fails.
                     */
                    refresh() {
                        this.$axios.get(this.src)
                            .then((response) => this.html = response.data.html)
                            .catch(() => {});
                    },
                },
            });
        </script>
    @endPushOnce
</x-admin::layouts>
