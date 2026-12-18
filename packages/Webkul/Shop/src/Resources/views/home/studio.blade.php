@php
    $children = $studioGroups->get($parentId ?? '', collect());
    $children = isset($parentId) ? $children : $children->where('after', $after);
@endphp

@if ($children->isNotEmpty())
    @unless (isset($parentId))
        <div class="studio-stage">
    @endunless

    @foreach ($children as $layer)
        <div
            data-layer="{{ $layer['id'] }}"
            data-kind="{{ $layer['type'] }}"
            @class(['studio-group' => in_array($layer['type'], ['box', 'columns'], true)])
        >
            @switch ($layer['type'])
                @case ('box')
                @case ('columns')
                    @include('shop::home.studio', ['parentId' => $layer['id']])
                    @break

                @case ('text')
                @case ('icon')
                    <span v-pre class="whitespace-pre-line">{{ $layer['text'] }}</span>
                    @break

                @case ('button')
                    @if ($layer['url'])
                        <a v-pre href="{{ $layer['url'] }}">{{ $layer['text'] }}</a>
                    @else
                        <span v-pre>{{ $layer['text'] }}</span>
                    @endif
                    @break

                @case ('image')
                    @if ($layer['url'])
                        <img v-pre src="{{ bagisto_theme_storage()->url($layer['url']) }}" alt="{{ $layer['text'] }}" loading="lazy">
                    @endif
                    @break

                @case ('video')
                    @if ($layer['url'])
                        <video v-pre controls playsinline preload="none" src="{{ bagisto_theme_storage()->url($layer['url']) }}" aria-label="{{ $layer['text'] }}"></video>
                    @endif
                    @break

                @case ('products')
                @case ('carousel')
                    @php
                        $filters = array_filter(['category_id' => $layer['category'], 'limit' => $layer['limit']]);

                        if ($layer['filter']) {
                            $filters[$layer['filter']] = 1;
                        }
                    @endphp

                    <x-shop::products.carousel
                        :title="$layer['text']"
                        :presentation="['layout' => $layer['type'] === 'products' ? 'grid' : 'slider', 'desktop' => 4, 'mobile' => 2]"
                        :src="route('shop.api.products.index', $filters + \Webkul\Shop\Http\Middleware\PreviewStorefrontPage::catalogQuery())"
                    />
                    @break
            @endswitch
        </div>
    @endforeach

    @unless (isset($parentId))
        </div>
    @endunless
@endif
