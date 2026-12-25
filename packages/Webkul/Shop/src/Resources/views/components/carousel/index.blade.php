@props(['options'])

@php
    $carouselImages = collect($options['images'] ?? [])
        ->map(function ($image) {
            $resolved = bagisto_theme_storage()->imageUrls($image['image'] ?? null);

            if (is_null($resolved)) {
                return null;
            }

            $position = \Webkul\Theme\SectionAppearance::imagePosition($image);
            $preserved = $position ? bagisto_theme_storage()->resizedUrl($image['image'], 'hero') : null;

            return array_merge($image, [
                'link'   => filled($image['link'] ?? null) ? url($image['link']) : null,
                'url'    => $preserved ?? $resolved['url'],
                'srcset' => $preserved
                    ? $resolved['url'].' 1920w, '.$preserved.' 1280w'
                    : $resolved['url'].' 1920w, '
                        .$resolved['srcset']['large'].' 1280w, '
                        .$resolved['srcset']['medium'].' 1024w, '
                        .$resolved['srcset']['small'].' 768w',
                'preload' => $preserved ?? $resolved['srcset']['small'],
                'position' => $position,
            ]);
        })
        ->filter()
        ->values()
        ->all();

    $firstImage = data_get($carouselImages, '0.url');
    $firstPosition = data_get($carouselImages, '0.position') ?? 'center';

    $firstImageSrcset = data_get($carouselImages, '0.srcset');

    $firstImagePreload = data_get($carouselImages, '0.preload');

    $firstImageTitle = data_get($carouselImages, '0.alt') ?? data_get($carouselImages, '0.title');
    $presentation = \Illuminate\Support\Arr::only($options, ['transition', 'transition_ms', 'autoplay_seconds', 'dot_active', 'dot_inactive', 'dot_size', 'dot_shape']);
@endphp

@if ($firstImage)
    {{--
        Preload the LCP image in <head> so the browser starts fetching it
        before HTML parse reaches the <img> tag. Directly targets the LCP
        "resource load delay" subpart Lighthouse reports as the biggest
        contributor on this page.
    --}}
    @push('meta')
        <link
            rel="preload"
            as="image"
            href="{{ $firstImagePreload }}"
            imagesrcset="{{ $firstImageSrcset }}"
            imagesizes="100vw"
            fetchpriority="high"
        >
    @endpush
@endif

<v-carousel :images="{{ json_encode($carouselImages) }}" :appearance='@json((object) $presentation)'>
    <div class="overflow-hidden">
        @if ($firstImage)
            {{--
                Server-rendered first slide so the browser can discover and
                fetch the LCP image immediately, before Vue mounts the
                carousel. `sizes="100vw"` declares the actual rendered width
                (the img has `w-screen`) so the browser picks the smallest
                srcset variant that satisfies viewport_px × DPR — mobile
                412 × 1.75 ≈ 721 → 768w small variant. The inline `style`
                supplies width/aspect-ratio so the LCP element can paint
                before the Tailwind CSS bundle finishes parsing on slow
                mobile CPU.
            --}}
            <img
                src="{{ $firstImage }}"
                srcset="{{ $firstImageSrcset }}"
                sizes="100vw"
                class="aspect-[2.743/1] max-h-screen w-screen select-none object-cover"
                style="width:100vw;aspect-ratio:2.743/1;max-height:100vh;object-fit:cover;object-position:{{ $firstPosition }};display:block"
                alt="{{ $firstImageTitle ?? trans('shop::app.home.index.image-carousel') }}"
                fetchpriority="high"
                decoding="sync"
            >
        @else
            <div class="shimmer aspect-[2.743/1] max-h-screen w-screen"></div>
        @endif
    </div>
</v-carousel>

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-carousel-template"
    >
        <div
            class="relative m-auto flex w-full overflow-hidden"
            @mouseenter="hovered = true; play()"
            @mouseleave="hovered = false; play()"
            @focusin="focused = true; play()"
            @focusout="focused = $event.currentTarget.contains($event.relatedTarget); play()"
            @keydown.left.prevent="navigate('prev')"
            @keydown.right.prevent="navigate('next')"
        >
            <!-- Slider -->
            <div
                class="translate-x-0 cursor-pointer ease-out"
                :class="appearance.transition === 'fade' ? 'grid' : 'inline-flex transition-transform motion-reduce:transition-none'"
                :style="{ transitionDuration: duration + 'ms' }"
                ref="sliderContainer"
            >
                <div
                    class="max-h-screen w-screen bg-cover bg-no-repeat"
                    v-for="(image, index) in images"
                    :key="index"
                    @click="visitLink(image)"
                    ref="slide"
                    :inert="index !== Math.abs(currentIndex)"
                    :class="appearance.transition === 'fade' ? 'col-start-1 row-start-1 transition-opacity motion-reduce:transition-none' : ''"
                    :style="appearance.transition === 'fade' ? { opacity: index === Math.abs(currentIndex) ? 1 : 0, transitionDuration: duration + 'ms' } : {}"
                >
                    <x-shop::media.images.lazy
                        class="aspect-[2.743/1] max-h-full w-full max-w-full select-none object-cover transition-transform duration-300 ease-in-out will-change-transform"
                        ::lazy="index === 0 ? false : true"
                        ::src="image.url"
                        ::srcset="image.srcset"
                        ::style="{ objectPosition: image.position }"
                        sizes="100vw"
                        ::alt="image?.alt ?? image?.title ?? ''"
                        tabindex="0"
                        @keydown.enter.prevent="visitLink(image)"
                        ::fetchpriority="index === 0 ? 'high' : 'low'"
                        ::decoding="index === 0 ? 'sync' : 'async'"
                    />
                </div>
            </div>

            <!-- Navigation -->
            <button
                type="button"
                class="icon-arrow-left absolute left-2.5 top-1/2 -mt-5.5 hidden w-auto rounded-full bg-black/80 p-3 text-2xl font-bold text-white opacity-30 transition-all md:inline-block"
                :class="{
                    'cursor-not-allowed': direction == 'ltr' && currentIndex == 0,
                    'cursor-pointer hover:opacity-100': direction == 'ltr' ? currentIndex > 0 : currentIndex <= 0
                }"
                aria-label="@lang('shop::app.components.carousel.previous')"
                v-if="images?.length >= 2"
                @click="navigate('prev')"
            >
            </button>

            <button
                type="button"
                class="icon-arrow-right absolute right-2.5 top-1/2 -mt-5.5 hidden w-auto rounded-full bg-black/80 p-3 text-2xl font-bold text-white opacity-30 transition-all md:inline-block"
                :class="{
                    'cursor-not-allowed': direction == 'rtl' && currentIndex == 0,
                    'cursor-pointer hover:opacity-100': direction == 'rtl' ? currentIndex < 0 : currentIndex >= 0
                }"
                aria-label="@lang('shop::app.components.carousel.next')"
                v-if="images?.length >= 2"
                @click="navigate('next')"
            >
            </button>

            <!-- Pagination -->
            <div v-if="images.length > 1 && appearance.dot_size !== 0" class="absolute bottom-5 left-0 flex w-full justify-center max-md:bottom-3.5 max-sm:bottom-2.5">
                <button
                    type="button"
                    v-for="(image, index) in images"
                    :key="index"
                    class="relative sm:p-2.5 mx-1 h-3 w-3 cursor-pointer rounded-full max-md:h-2 max-md:w-2 max-sm:h-1.5 max-sm:w-1.5 p-2 transition-all duration-300 before:absolute before:-inset-1 focus-visible:ring-2 focus-visible:ring-navyBlue focus-visible:ring-offset-2 focus-visible:outline-hidden"
                    :class="{
                        'bg-navyBlue': index === Math.abs(currentIndex),
                        'opacity-30 bg-gray-500': index !== Math.abs(currentIndex),
                        'storefront-carousel-dot': appearance.dot_size,
                    }"
                    :style="dotStyle(index)"
                    :aria-current="index === Math.abs(currentIndex) ? 'true' : null"
                    :aria-label="'Go to slide ' + (index + 1)"
                    @click="navigateByPagination(index)"
                >
                </button>
            </div>

            <button
                v-if="autoplayDelay > 0 && images.length > 1 && ! reducedMotion"
                type="button"
                class="absolute end-3 bottom-3 rounded bg-black/80 px-3 py-2 text-sm text-white"
                :aria-label="paused ? @js(trans('admin::storefront.carousel-play')) : @js(trans('admin::storefront.carousel-pause'))"
                @click="paused = ! paused; play()"
            >
                @{{ paused ? '▶' : '❚❚' }}
            </button>
        </div>
    </script>

    <script type="module">
        app.component("v-carousel", {
            template: '#v-carousel-template',

            props: ['images', 'appearance'],

            data() {
                return {
                    isDragging: false,
                    startPos: 0,
                    currentTranslate: 0,
                    prevTranslate: 0,
                    animationID: 0,
                    currentIndex: 0,
                    slider: '',
                    slides: [],
                    autoPlayInterval: null,
                    direction: 'ltr',
                    startFrom: 1,
                    paused: false,
                    hovered: false,
                    focused: false,
                    motionPreference: null,
                    reducedMotion: false,
                    startTimer: null,
                    idleCallback: null,
                };
            },

            computed: {
                duration() {
                    return this.appearance.transition === 'none' || this.reducedMotion ? 0 : this.appearance.transition_ms ?? 700;
                },

                autoplayDelay() {
                    const seconds = this.appearance.autoplay_seconds ?? 5;

                    return seconds > 0 ? Math.max(3, seconds) * 1000 : 0;
                },
            },

            mounted() {
                this.motionPreference = window.matchMedia('(prefers-reduced-motion: reduce)');
                this.updateMotionPreference();
                this.motionPreference.addEventListener('change', this.updateMotionPreference);
                this.slider = this.$refs.sliderContainer;

                if (
                    this.$refs.slide
                    && typeof this.$refs.slide[Symbol.iterator] === 'function'
                ) {
                    this.slides = Array.from(this.$refs.slide);
                }

                if ('requestIdleCallback' in window) {
                    this.idleCallback = requestIdleCallback(this.start);
                } else {
                    this.start();
                }
            },

            beforeUnmount() {
                this.cleanup();
            },

            methods: {
                start() {
                    this.init();
                    this.startTimer = setTimeout(this.play, 4000);
                },

                updateMotionPreference() {
                    this.reducedMotion = this.motionPreference.matches;
                    this.play();
                },

                dotStyle(index) {
                    const color = index === Math.abs(this.currentIndex) ? this.appearance.dot_active : this.appearance.dot_inactive;
                    const size = this.appearance.dot_size;

                    return {
                        ...(color ? { backgroundColor: color, '--carousel-dot-color': color, opacity: 1 } : {}),
                        ...(size ? { '--carousel-dot-size': size + 'px' } : {}),
                        borderRadius: this.appearance.dot_shape === 'square' ? '0' : null,
                    };
                },

                init() {
                    this.direction = document.dir;

                    if (this.direction == 'rtl') {
                        this.startFrom = -1;
                    }

                    this.slides.forEach((slide, index) => {
                        slide.querySelector('img')?.addEventListener('dragstart', (e) => e.preventDefault());

                        slide.addEventListener('mousedown', this.handleDragStart);

                        slide.addEventListener('touchstart', this.handleDragStart, { passive: true });

                        slide.addEventListener('mouseup', this.handleDragEnd);

                        slide.addEventListener('mouseleave', this.handleDragEnd);

                        slide.addEventListener('touchend', this.handleDragEnd, { passive: true });

                        slide.addEventListener('mousemove', this.handleDrag);

                        slide.addEventListener('touchmove', this.handleDrag, { passive: true });
                    });

                    window.addEventListener('resize', this.setPositionByIndex);
                },

                handleDragStart(event) {
                    this.startPos = event.type === 'mousedown' ? event.clientX : event.touches[0].clientX;

                    this.isDragging = true;

                    this.animationID = requestAnimationFrame(this.animation);
                },

                handleDrag(event) {
                    if (! this.isDragging) {
                        return;
                    }

                    const currentPosition = event.type === 'mousemove' ? event.clientX : event.touches[0].clientX;

                    this.currentTranslate = this.prevTranslate + currentPosition - this.startPos;
                },

                handleDragEnd(event) {
                    clearInterval(this.autoPlayInterval);

                    cancelAnimationFrame(this.animationID);

                    this.isDragging = false;

                    const movedBy = this.currentTranslate - this.prevTranslate;

                    if (this.direction == 'ltr') {
                        if (
                            movedBy < -100
                            && this.currentIndex < this.slides.length - 1
                        ) {
                            this.currentIndex += 1;
                        }

                        if (
                            movedBy > 100
                            && this.currentIndex > 0
                        ) {
                            this.currentIndex -= 1;
                        }
                    } else {
                        if (
                            movedBy > 100
                            && this.currentIndex < this.slides.length - 1
                        ) {
                            if (Math.abs(this.currentIndex) != this.slides.length - 1) {
                                this.currentIndex -= 1;
                            }
                        }

                        if (
                            movedBy < -100
                            && this.currentIndex < 0
                        ) {
                            this.currentIndex += 1;
                        }
                    }

                    this.setPositionByIndex();

                    this.play();
                },

                animation() {
                    this.setSliderPosition();

                    if (this.isDragging) {
                        requestAnimationFrame(this.animation);
                    }
                },

                setPositionByIndex() {
                    this.currentTranslate = this.currentIndex * -window.innerWidth;

                    this.prevTranslate = this.currentTranslate;

                    this.setSliderPosition();
                },

                setSliderPosition() {
                    if (this.slider && this.appearance.transition !== 'fade') {
                        this.slider.style.transform = `translateX(${this.currentTranslate}px)`;
                    }
                },

                visitLink(image) {
                    if (image.link) {
                        window.location.href = image.link;
                    }
                },

                navigate(type) {
                    clearInterval(this.autoPlayInterval);

                    if (this.direction === 'rtl') {
                        type === 'next' ? this.prev() : this.next();
                    } else {
                        type === 'next' ? this.next() : this.prev();
                    }

                    this.setPositionByIndex();

                    this.play();
                },

                next() {
                    this.currentIndex = (this.currentIndex + this.startFrom) % this.images.length;
                },

                prev() {
                    this.currentIndex = this.direction == 'ltr'
                        ? this.currentIndex > 0 ? this.currentIndex - 1 : 0
                        : this.currentIndex < 0 ? this.currentIndex + 1 : 0;
                },

                navigateByPagination(index) {
                    this.direction == 'rtl' ? index = -index : '';

                    clearInterval(this.autoPlayInterval);

                    this.currentIndex = index;

                    this.setPositionByIndex();

                    this.play();
                },

                play() {
                    clearInterval(this.autoPlayInterval);

                    if (! this.autoplayDelay || this.images.length < 2 || this.paused || this.hovered || this.focused || this.reducedMotion) {
                        return;
                    }

                    this.autoPlayInterval = setInterval(() => {
                        this.currentIndex = (this.currentIndex + this.startFrom) % this.images.length;

                        this.setPositionByIndex();
                    }, this.autoplayDelay);
                },

                cleanup() {
                    // Clear intervals and animation frames
                    clearInterval(this.autoPlayInterval);
                    clearTimeout(this.startTimer);
                    if (this.idleCallback !== null) {
                        cancelIdleCallback(this.idleCallback);
                    }
                    this.motionPreference?.removeEventListener('change', this.updateMotionPreference);
                    cancelAnimationFrame(this.animationID);

                    // Remove event listeners
                    if (this.slides) {
                        this.slides.forEach(slide => {
                            slide.removeEventListener('mousedown', this.handleDragStart);
                            slide.removeEventListener('touchstart', this.handleDragStart);
                            slide.removeEventListener('mouseup', this.handleDragEnd);
                            slide.removeEventListener('mouseleave', this.handleDragEnd);
                            slide.removeEventListener('touchend', this.handleDragEnd);
                            slide.removeEventListener('mousemove', this.handleDrag);
                            slide.removeEventListener('touchmove', this.handleDrag);
                        });
                    }

                    window.removeEventListener('resize', this.setPositionByIndex);
                },
            },
        });
    </script>
@endpushOnce
