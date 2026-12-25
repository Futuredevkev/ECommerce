<template v-if="selectedProductOptions.product.type == 'dish'">
    <v-dish-choices
        :key="selectedProductOptions.product.id"
        :product="selectedProductOptions.product"
    ></v-dish-choices>
</template>

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-dish-choices-template"
    >
        <div class="grid gap-4 p-4 text-sm text-gray-800 dark:text-white">
            <p class="font-semibold">@{{ product.name }}</p>

            <div
                class="shimmer h-24 w-full"
                v-if="isLoading"
            ></div>

            <p
                class="text-red-600"
                role="alert"
                v-if="hasFailed"
            >
                @lang('food::app.unavailable')
            </p>

            <fieldset
                v-for="group in groups"
                :key="group.id"
                class="grid gap-2 rounded border border-gray-200 p-3 dark:border-gray-800"
            >
                <legend class="px-1 font-semibold">@{{ group.name }}</legend>

                <p class="text-xs text-gray-600 dark:text-gray-300">
                    @lang('food::app.minimum-extras') @{{ group.minimum }} · @lang('food::app.maximum-extras') @{{ group.maximum }}
                </p>

                <label
                    v-for="choice in group.choices"
                    :key="choice.id"
                    class="flex min-h-10 items-center justify-between gap-3"
                    :class="{ 'opacity-50': ! isOffered(choice) }"
                >
                    <span>
                        @{{ choice.label }} · @{{ choice.price }}

                        <template v-if="! choice.active">(@lang('food::app.no-stock'))</template>
                    </span>

                    <input
                        type="hidden"
                        :name="`food_choices[${group.id}][${choice.id}]`"
                        :value="quantityOf(choice)"
                    />

                    <input
                        v-if="group.maximum === 1 || choice.removable"
                        :type="group.maximum === 1 && group.minimum === 1 ? 'radio' : 'checkbox'"
                        class="size-5"
                        :checked="quantityOf(choice) > 0"
                        :disabled="! isOffered(choice)"
                        @change="choose(group, choice, $event.target.checked ? 1 : 0)"
                    />

                    <input
                        v-else
                        type="number"
                        class="w-20 rounded border border-gray-200 p-2 dark:border-gray-800 dark:bg-gray-950"
                        min="0"
                        :max="group.maximum"
                        :value="quantityOf(choice)"
                        :disabled="! isOffered(choice)"
                        @input="choose(group, choice, Number($event.target.value) || 0)"
                    />
                </label>
            </fieldset>
        </div>
    </script>

    <script type="module">
        app.component('v-dish-choices', {
            template: '#v-dish-choices-template',

            props: ['product'],

            data() {
                return {
                    isLoading: true,

                    hasFailed: false,

                    groups: [],

                    quantities: {},
                };
            },

            mounted() {
                this.$axios.get("{{ route('admin.sales.orders.dish_choices', [request()->route('cartId') ?? 0, ':id']) }}".replace(':id', this.product.id))
                    .then(response => this.groups = response.data.data)
                    .catch(() => this.hasFailed = true)
                    .finally(() => this.isLoading = false);
            },

            methods: {
                /**
                 * Keep the quantity of a choice, leaving a group that takes one with only that one.
                 */
                choose(group, choice, quantity) {
                    if (group.maximum === 1) {
                        group.choices.forEach(other => this.quantities[other.id] = 0);
                    }

                    this.quantities[choice.id] = quantity;
                },

                /**
                 * Whether a choice is in stock and the size it depends on is the chosen one.
                 */
                isOffered(choice) {
                    return choice.active
                        && (! choice.requires_choice || this.quantities[choice.requires_choice] > 0);
                },

                /**
                 * How many of a choice the order asks for.
                 */
                quantityOf(choice) {
                    return this.isOffered(choice) ? (this.quantities[choice.id] ?? 0) : 0;
                },
            },
        });
    </script>
@endPushOnce
