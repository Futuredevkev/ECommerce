@php
    $presentation = (array) ($presentation ?? []);
    $displayPresentation = \Webkul\Theme\Sections\CatalogCarousel::presentation($presentation);
@endphp

<v-products-carousel
    src="{{ $src }}"
    title="{{ $title }}"
    navigation-link="{{ $navigationLink ?? '' }}"
    :presentation='@json($displayPresentation)'
>
    <x-shop::shimmer.products.carousel :navigation-link="$navigationLink ?? false" />
</v-products-carousel>

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-products-carousel-template"
    >
        <div
            class="container max-lg:px-8 max-sm:px-4!"
            :class="presentation.layout ? 'storefront-catalog-section' : 'mt-20 max-md:mt-8 max-sm:mt-7'"
            v-if="! isLoading && products.length"
        >
            <div class="flex items-start justify-between gap-4">
                <h2
                    class="min-w-0 flex-1 font-dmserif text-3xl wrap-anywhere max-md:text-2xl max-sm:text-xl"
                    :style="presentation.titleStyle"
                >
                    @{{ title }}
                </h2>

                <div class="flex shrink-0 items-center justify-between gap-8">
                    <a
                        :href="navigationLink"
                        class="hidden py-1 max-lg:flex"
                        v-if="navigationLink && ! presentation.layout"
                    >
                        <p class="items-center text-xl max-md:text-base max-sm:text-sm">
                            <span v-text="presentation.linkLabel || defaultLinkLabel"></span>

                            <span class="icon-arrow-right text-2xl max-md:text-lg max-sm:text-sm"></span>
                        </p>
                    </a>

                    <template v-if="presentation.showArrows !== false && (presentation.layout === 'slider' || (! presentation.layout && products.length > 3))">
                        <span
                            v-if="presentation.layout || products.length > 4 || (products.length > 3 && isScreenMax2xl)"
                            class="icon-arrow-left-stylish rtl:icon-arrow-right-stylish inline-block cursor-pointer text-2xl max-lg:hidden"
                            role="button"
                            aria-label="@lang('shop::app.components.products.carousel.previous')"
                            tabindex="0"
                            @click="swipeLeft"
                            @keydown.enter.prevent="swipeLeft"
                            @keydown.space.prevent="swipeLeft"
                        >
                        </span>

                        <span
                            v-if="presentation.layout || products.length > 4 || (products.length > 3 && isScreenMax2xl)"
                            class="icon-arrow-right-stylish rtl:icon-arrow-left-stylish inline-block cursor-pointer text-2xl max-lg:hidden"
                            role="button"
                            aria-label="@lang('shop::app.components.products.carousel.next')"
                            tabindex="0"
                            @click="swipeRight"
                            @keydown.enter.prevent="swipeRight"
                            @keydown.space.prevent="swipeRight"
                        >
                        </span>
                    </template>
                </div>
            </div>

            <div
                ref="swiperContainer"
                class="flex gap-8 pb-2.5 [&>*]:flex-0 mt-10 overflow-auto scroll-smooth scrollbar-hide max-md:gap-7 max-md:mt-5 max-sm:gap-4 max-md:pb-0 max-md:whitespace-nowrap"
                :class="presentation.layout ? 'storefront-catalog-items' : ''"
                :data-layout="presentation.layout"
                :style="presentation.layout ? { '--catalog-desktop-columns': Number(presentation.desktop), '--catalog-mobile-columns': Number(presentation.mobile) } : null"
            >
                <x-shop::products.card
                    class="min-w-72.75 max-md:h-fit max-md:min-w-56 max-sm:min-w-48"
                    v-for="product in products"
                />
            </div>

            <a
                :href="navigationLink"
                class="secondary-button mx-auto block w-fit max-w-full rounded-2xl px-6 py-3 text-center text-base max-md:rounded-lg"
                :class="presentation.layout ? 'mt-7 md:mt-9' : 'mt-5 max-lg:mt-0 max-lg:hidden max-lg:py-3.5'"
                v-if="navigationLink"
            >
                <span v-text="presentation.linkLabel || defaultLinkLabel"></span>
            </a>
        </div>

        <p
            v-else-if="! isLoading && ! failedToLoad && presentation.emptyText"
            class="container px-4 py-8 text-center wrap-anywhere"
            v-text="presentation.emptyText"
        ></p>

        <!-- Product Card Listing -->
        <template v-if="isLoading">
            <x-shop::shimmer.products.carousel :navigation-link="$navigationLink ?? false" />
        </template>
    </script>

    <script type="module">
        app.component('v-products-carousel', {
            template: '#v-products-carousel-template',

            props: {
                src: String,
                title: String,
                navigationLink: String,
                presentation: { type: Object, default: () => ({}) },
            },

            data() {
                return {
                    isLoading: true,
                    failedToLoad: false,
                    defaultLinkLabel: @js(trans('shop::app.components.products.carousel.view-all')),

                    products: [],

                    offset: 323,

                    isScreenMax2xl: window.innerWidth <= 1440,
                };
            },

            mounted() {
                this.getProducts();
            },

            created() {
                window.addEventListener('resize', this.updateScreenSize);
            },

            beforeUnmount() {
                window.removeEventListener('resize', this.updateScreenSize);
            },

            methods: {
                getProducts() {
                    this.$axios.get(this.src)
                        .then(response => {
                            this.isLoading = false;

                            this.products = response.data.data;
                        })
                        .catch(() => { this.failedToLoad = true; this.products = []; })
                        .finally(() => this.isLoading = false);
                },

                updateScreenSize() {
                    this.isScreenMax2xl = window.innerWidth <= 1440;
                },

                swipeLeft() {
                    const container = this.$refs.swiperContainer;

                    container.scrollBy({ left: (container.dir === 'rtl' || document.dir === 'rtl' ? 1 : -1) * (this.presentation.layout ? container.clientWidth : this.offset), behavior: this.presentation.scroll_motion === 'motion-none' || window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'auto' });
                },

                swipeRight() {
                    const container = this.$refs.swiperContainer;

                    if (this.presentation.layout) {
                        container.scrollBy({ left: (document.dir === 'rtl' ? -1 : 1) * container.clientWidth, behavior: this.presentation.scroll_motion === 'motion-none' || window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'auto' });

                        return;
                    }

                    // Check if scroll reaches the end
                    if (container.scrollLeft + container.clientWidth >= container.scrollWidth) {
                        // Reset scroll to the beginning
                        container.scrollLeft = 0;
                    } else {
                        // Scroll to the right
                        container.scrollLeft += this.offset;
                    }
                },
            },
        });
    </script>
@endPushOnce
