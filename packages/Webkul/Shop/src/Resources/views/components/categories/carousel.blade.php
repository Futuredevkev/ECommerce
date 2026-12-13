@php
    $presentation = (array) ($presentation ?? []);
    $displayPresentation = \Webkul\Theme\Sections\CatalogCarousel::presentation($presentation);
@endphp

<v-categories-carousel
    src="{{ $src }}"
    title="{{ $title }}"
    navigation-link="{{ $navigationLink ?? '' }}"
    :presentation='@json($displayPresentation)'
>
    <x-shop::shimmer.categories.carousel
        :count="8"
        :navigation-link="$navigationLink ?? false"
    />
</v-categories-carousel>

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-categories-carousel-template"
    >
        <div
            class="container max-lg:px-8"
            :class="presentation.layout ? 'storefront-catalog-section max-md:px-4!' : 'mt-14 max-md:mt-7 max-md:px-0! max-sm:mt-5'"
            v-if="! isLoading && categories?.length"
        >
            <h2
                class="font-dmserif text-3xl wrap-anywhere max-md:text-2xl"
                :class="presentation.layout ? 'mb-6 md:mb-8' : 'mb-4 max-md:px-4'"
                :style="presentation.titleStyle"
                v-if="title"
                v-text="title"
            ></h2>

            <div class="relative">
                <div
                    ref="swiperContainer"
                    class="scrollbar-hide flex gap-10 overflow-auto scroll-smooth max-lg:gap-4"
                    :class="presentation.layout ? 'storefront-catalog-items' : ''"
                    :data-layout="presentation.layout"
                    :style="presentation.layout ? { '--catalog-desktop-columns': Number(presentation.desktop), '--catalog-mobile-columns': Number(presentation.mobile) } : null"
                >
                    <div
                        class="grid min-w-30 max-w-30 grid-cols-1 justify-items-center gap-4 font-medium max-md:min-w-20 max-md:max-w-20 max-md:gap-2.5 max-md:first:ml-4 max-sm:min-w-15 max-sm:max-w-15 max-sm:gap-1.5"
                        v-for="category in categories"
                    >
                        <a
                            :href="category.slug"
                            class="h-27.5 w-27.5 rounded-full bg-zinc-100 max-md:h-20 max-md:w-20 max-sm:h-15 max-sm:w-15"
                            :aria-label="category.name"
                        >
                            <x-shop::media.images.lazy
                                ::src="category.logo?.small_image_url || fallback"
                                ::srcset="`
                                    ${(category.logo?.small_image_url || fallback)} 80w,
                                    ${(category.logo?.medium_image_url || fallback)} 110w,
                                    ${(category.logo?.large_image_url || fallback)} 220w
                                `"
                                sizes="(max-width: 640px) 60px, 110px"
                                width="110"
                                height="110"
                                class="w-full rounded-full max-sm:h-15 max-sm:w-15"
                                ::alt="category.name"
                            />
                        </a>

                        <a
                            :href="category.slug"
                            class=""
                        >
                            <p
                                class="line-clamp-2 text-center text-lg text-black wrap-anywhere max-md:text-base max-md:font-normal max-sm:text-sm"
                                :title="category.name"
                                v-text="category.name"
                            >
                            </p>
                        </a>
                    </div>
                </div>

                <button
                    type="button"
                    v-if="presentation.layout !== 'grid' && presentation.showArrows !== false"
                    class="icon-arrow-left-stylish absolute -left-10 top-9 flex h-12.5 w-12.5 cursor-pointer items-center justify-center rounded-full border border-black bg-white text-2xl transition hover:bg-black hover:text-white max-lg:-left-7 max-md:hidden"
                    aria-label="@lang('shop::app.components.carousel.previous')"
                    @click="swipeLeft"
                >
                </button>

                <button
                    type="button"
                    v-if="presentation.layout !== 'grid' && presentation.showArrows !== false"
                    class="icon-arrow-right-stylish absolute -right-6 top-9 flex h-12.5 w-12.5 cursor-pointer items-center justify-center rounded-full border border-black bg-white text-2xl transition hover:bg-black hover:text-white max-lg:-right-7 max-md:hidden"
                    aria-label="@lang('shop::app.components.carousel.next')"
                    @click="swipeRight"
                >
                </button>
            </div>

            <a
                v-if="navigationLink"
                :href="navigationLink"
                class="secondary-button mx-auto mt-7 block w-fit max-w-full rounded-2xl px-6 py-3 text-center text-base wrap-anywhere max-md:rounded-lg"
                v-text="presentation.linkLabel || defaultLinkLabel"
            ></a>
        </div>

        <p
            v-else-if="! isLoading && ! failedToLoad && presentation.emptyText"
            class="container px-4 py-8 text-center wrap-anywhere"
            v-text="presentation.emptyText"
        ></p>

        <!-- Category Carousel Shimmer -->
        <template v-if="isLoading">
            <x-shop::shimmer.categories.carousel
                :count="8"
                :navigation-link="$navigationLink ?? false"
            />
        </template>
    </script>

    <script type="module">
        app.component('v-categories-carousel', {
            template: '#v-categories-carousel-template',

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

                    categories: [],

                    offset: 323,

                    fallback: "{{ product_image()->getPlaceholderUrl('small') }}"
                };
            },

            mounted() {
                this.getCategories();
            },

            methods: {
                /**
                 * Load the categories the carousel shows.
                 */
                getCategories() {
                    this.$axios.get(this.src)
                        .then(response => {
                            this.isLoading = false;

                            this.categories = response.data.data;
                        })
                        .catch(() => { this.failedToLoad = true; this.categories = []; })
                        .finally(() => this.isLoading = false);
                },

                /**
                 * Scroll the carousel back by one step.
                 */
                swipeLeft() {
                    const container = this.$refs.swiperContainer;

                    container.scrollBy({ left: (document.dir === 'rtl' ? 1 : -1) * (this.presentation.layout ? container.clientWidth : this.offset), behavior: this.presentation.scroll_motion === 'motion-none' || window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'auto' });
                },

                /**
                 * Scroll the carousel forward by one step.
                 */
                swipeRight() {
                    const container = this.$refs.swiperContainer;

                    container.scrollBy({ left: (document.dir === 'rtl' ? -1 : 1) * (this.presentation.layout ? container.clientWidth : this.offset), behavior: this.presentation.scroll_motion === 'motion-none' || window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'auto' });
                },
            },
        });
    </script>
@endPushOnce
