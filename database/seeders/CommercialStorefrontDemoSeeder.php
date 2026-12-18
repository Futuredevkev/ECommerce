<?php

namespace Database\Seeders;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use LogicException;
use Webkul\Attribute\Repositories\AttributeFamilyRepository;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Category\Contracts\Category;
use Webkul\Category\Repositories\CategoryRepository;
use Webkul\Core\Contracts\Channel;
use Webkul\Core\Repositories\ChannelRepository;
use Webkul\Core\Repositories\CoreConfigRepository;
use Webkul\Core\Repositories\LocaleRepository;
use Webkul\Food\Repositories\IngredientRepository;
use Webkul\Food\Repositories\ModifierGroupRepository;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\Theme\Repositories\SectionRepository;

class CommercialStorefrontDemoSeeder extends Seeder
{
    /**
     * Import the photographed catalogs into dedicated local testing channels.
     */
    public function run(
        ChannelRepository $channels,
        CategoryRepository $categories,
        ProductRepository $products,
        AttributeFamilyRepository $families,
        AttributeRepository $attributes,
        LocaleRepository $locales,
        CoreConfigRepository $configuration,
        SectionRepository $sections,
        ModifierGroupRepository $modifiers,
        IngredientRepository $ingredients,
    ): void {
        if (! app()->environment('testing')) {
            throw new LogicException('The storefront demos require APP_ENV=testing.');
        }

        Model::reguard();

        $catalogs = require __DIR__.'/storefront-demos/catalogs.php';
        $default = core()->getDefaultChannel();
        $source = $default->inventory_sources()->firstOrFail();
        $locale = $locales->findOneByField('code', 'es') ?? $locales->create([
            'code' => 'es',
            'name' => 'Español',
            'direction' => 'ltr',
        ]);
        $family = $families->findOneByField('code', 'default');
        $port = parse_url(config('app.url'), PHP_URL_PORT);

        foreach ($catalogs as $code => $catalog) {
            $isRestaurant = $code === 'forno-sur';
            $fixture = $isRestaurant ? $code : 'demo-'.$code;
            $host = $catalog['hostname'] ?? $code.'.localhost';
            $hostname = $host.($port ? ':'.$port : '');
            $channel = $channels->findOneByField('code', $fixture);

            if ($channel && ! in_array($channel->hostname, [$host, $hostname], true)) {
                throw new LogicException('The demo channel code conflicts with an existing channel.');
            }

            if ($channel?->hostname === $host && $channel->hostname !== $hostname) {
                $channel = $channels->update([
                    'hostname' => $hostname,
                    'locales' => $channel->locales->modelKeys(),
                    'currencies' => $channel->currencies->modelKeys(),
                    'inventory_sources' => $channel->inventory_sources->modelKeys(),
                    'logo' => $channel->logo,
                    'favicon' => $channel->favicon,
                ], $channel->id);
            }

            $published = $channel
                ? $sections->findOneOfType('brand', $channel->id, $channel->theme, $channel->default_locale->code)
                : null;

            if ($published && $isRestaurant) {
                continue;
            }

            $root = $this->category($categories, $fixture, $catalog['name'], null, 0);

            if ($channel && (int) $channel->root_category_id !== (int) $root->id) {
                throw new LogicException('The demo channel points to another catalog.');
            }

            $filterCodes = match ($code) {
                'forno-sur' => ['price'],
                'orilla' => ['price', 'color', 'size', 'brand'],
                default => [],
            };

            if ($filterCodes && $root->filterableAttributes->isEmpty()) {
                $filterIds = $attributes->findWhereIn('code', $filterCodes)->modelKeys();
                $categories->setFilterableAttributes($root->id, $filterIds);
            }

            $channel ??= $channels->create([
                'code' => $fixture,
                'name' => $catalog['name'],
                'description' => $catalog['description'],
                'logo_alt' => $catalog['name'],
                'home_seo' => [
                    'meta_title' => $catalog['name'].' · '.$catalog['title'],
                    'meta_description' => $catalog['description'],
                ],
                'hostname' => $hostname,
                'theme' => $catalog['template'] ?? $code,
                'root_category_id' => $root->id,
                'default_locale_id' => $locale->id,
                'base_currency_id' => $default->base_currency_id,
                'locales' => [$locale->id],
                'currencies' => [$default->base_currency_id],
                'inventory_sources' => [$source->id],
            ]);

            $position = 0;
            $pizzas = [];

            foreach ($catalog['categories'] as $slug => [$label, $items]) {
                $category = $this->category($categories, $fixture.'-'.$slug, $label, $root->id, ++$position, $this->image($code, array_key_first($items).'.jpg'));

                if ($published) {
                    continue;
                }

                foreach ($items as $image => [$name, $price, $description]) {
                    $sku = $fixture.'-'.($isRestaurant ? $image : Str::slug($name));
                    $product = $products->findOneByField('sku', $sku);
                    $isPizza = $isRestaurant && $slug === 'pizzas';
                    $product ??= $products->create([
                        'type' => $isPizza ? 'dish' : 'simple',
                        'sku' => $sku,
                        'attribute_family_id' => $family->id,
                    ]);

                    if ($isPizza) {
                        $pizzas[] = $product->id;
                    }

                    if ($product->images->isNotEmpty()) {
                        continue;
                    }

                    $products->update([
                        'sku' => $sku,
                        'channel' => $channel->code,
                        'locale' => $locale->code,
                        'name' => $name,
                        'url_key' => $sku,
                        'short_description' => $description,
                        'description' => $description,
                        'status' => 1,
                        'visible_individually' => 1,
                        'guest_checkout' => 1,
                        'manage_stock' => 1,
                        'price' => $price,
                        'weight' => 1,
                        'inventories' => [$source->id => 24],
                        'categories' => [$category->id],
                        'channels' => [$channel->id],
                        'images' => [
                            'files' => ['new' => $this->image($code, $image.'.jpg')],
                            'meta' => ['new' => ['alt_text' => $name]],
                        ],
                    ], $product->id);

                    Event::dispatch('catalog.product.update.after', $product->fresh());
                }
            }

            if ($published) {
                continue;
            }

            if ($isRestaurant) {
                $this->configureRestaurant($modifiers, $ingredients, $channel->id, $pizzas);
            }

            $configuration->create([
                'channel' => $channel->code,
                'sales' => [
                    'carriers' => $isRestaurant ? [
                        'meal' => [
                            'active' => 1,
                            'pickup' => 1,
                            'delivery' => 1,
                            'country' => 'UY',
                            'postcodes' => '11*',
                            'delivery_fee' => '3.00',
                            'delivery_minimum' => '10.00',
                            'opening_time' => '12:00',
                            'closing_time' => '23:30',
                            'days' => '1,2,3,4,5,6,7',
                            'slot_minutes' => 30,
                            'capacity' => 6,
                        ],
                    ] : ['flatrate' => ['active' => 1]],
                    'payment_methods' => ['cashondelivery' => ['active' => 1, 'title' => 'Efectivo al recibir']],
                ],
            ]);

            $this->publish($sections, $channel, $root, $code, $catalog, $locale->code);
        }
    }

    /**
     * Create a category through Bagisto's standard local-media upload path.
     */
    protected function category(CategoryRepository $categories, string $slug, string $name, ?int $parent, int $position, ?UploadedFile $image = null): Category
    {
        if ($category = $categories->findBySlug($slug)) {
            if ($image && ! $category->logo_path) {
                $categories->uploadImages(['logo_path' => ['new' => $image]], $category);
            }

            return $category;
        }

        $data = [
            'slug' => $slug,
            'name' => $name,
            'locale' => 'all',
            'parent_id' => $parent,
            'position' => $position,
            'status' => 1,
            'display_mode' => 'products_only',
        ];

        if (! $image) {
            return $categories->create($data);
        }

        return $categories->create($data + [
            'logo_path' => ['new' => $image],
            'logo_meta' => ['new' => ['alt_text' => $name]],
        ]);
    }

    /**
     * Stage and publish the demo imagery and copy through the visual editor's repository.
     */
    protected function publish(SectionRepository $sections, Channel $channel, Category $root, string $code, array $catalog, string $locale): void
    {
        $theme = $channel->theme;
        $drafts = $sections->stageTemplate($channel->id, $theme, $catalog['template'] ?? $code, [$locale], $catalog['name'], 'catalog');

        if ($code === 'forno-sur') {
            $this->stageGallery($sections, $channel, $locale, ((int) $drafts->max('sort_order')) + 1);
        }

        foreach ($drafts as $section) {
            $options = $section->translate($locale)->draft_options;
            $changes = match ($section->type) {
                'brand' => [
                    'logo' => $sections->storeImage($section->id, $this->image($code, 'logo.png')),
                    'favicon' => $sections->storeImage($section->id, $this->image($code, 'favicon.png')),
                ],
                'hero' => [
                    'design' => $theme,
                    'title' => $catalog['title'],
                    'description' => $catalog['description'],
                    'link_label' => $catalog['cta'],
                    'image' => $sections->storeImage($section->id, $this->image($code, 'hero.jpg')),
                    'alt' => $catalog['hero_alt'],
                    'focus' => $catalog['hero_focus'] ?? 50,
                    'layout' => $catalog['hero_layout'] ?? $options['layout'],
                ],
                'category_carousel' => ['title' => $catalog['categories_title'], 'filters' => ['parent_id' => [$root->id], 'sort' => 'asc', 'limit' => 8]],
                'product_carousel' => [
                    'title' => $catalog['products_title'],
                    'filters' => ['limit' => 12],
                    'layout' => $code === 'forno-sur' ? 'grid' : $options['layout'],
                ],
                default => [],
            };

            if ($changes) {
                $sections->saveDraft($section->id, $locale, $changes + $options);
            }
        }

        $sections->publishDesign($channel->id, $theme)
            ->each(fn ($section) => Event::dispatch('section.update.after', $section));
    }

    /**
     * Make Forno Sur reproducible after a fresh test installation.
     */
    protected function configureRestaurant(ModifierGroupRepository $modifiers, IngredientRepository $ingredients, int $channelId, array $pizzas): void
    {
        $balances = [];

        foreach (['Mozzarella' => 32, 'Hongos asados' => 4, 'Miel picante' => 12, 'Aceitunas' => 0] as $label => $stock) {
            $attributes = ['channel_id' => $channelId, 'name' => $label];
            $balances[$label] = ($ingredients->findWhere($attributes)->first() ?? $ingredients->create($attributes + ['stock' => $stock]))->id;
        }

        foreach ([
            ['Tamaños Forno Sur', 1, 1, [
                ['Personal · 25 cm', 0],
                ['Familiar · 32 cm', 4],
            ]],
            ['Extras Forno Sur', 0, 3, [
                ['Fior di latte extra', 2, 'Mozzarella'],
                ['Hongos asados', 2, 'Hongos asados'],
                ['Miel picante', 1, 'Miel picante'],
                ['Aceitunas', 1, 'Aceitunas'],
            ]],
            ['Ingredientes opcionales Forno Sur', 0, 2, [
                ['Sin albahaca', 0, null, true],
                ['Sin orégano', 0, null, true],
            ]],
        ] as [$name, $minimum, $maximum, $choices]) {
            if ($modifiers->findOneByField('name', $name)) {
                continue;
            }

            $modifiers->saveGroup(null, [
                'name' => $name,
                'minimum' => $minimum,
                'maximum' => $maximum,
                'choices' => array_map(fn (array $choice) => [
                    'id' => (string) Str::uuid(),
                    'label' => $choice[0],
                    'price' => $choice[1],
                    'ingredient_id' => $balances[$choice[2] ?? ''] ?? null,
                    'ingredient_units' => isset($choice[2]) ? 1 : 0,
                    'removable' => $choice[3] ?? false,
                    'active' => true,
                ], $choices),
            ], $pizzas);
        }
    }

    /**
     * Stage the photographs below the menu with the original carousel settings.
     */
    protected function stageGallery(SectionRepository $sections, Channel $channel, string $locale, int $position): void
    {
        $gallery = $sections->create([
            'channel_id' => $channel->id,
            'theme_code' => $channel->theme,
            'type' => 'image_carousel',
            'name' => 'Fotos del horno',
            'status' => false,
            'draft_status' => true,
            'sort_order' => $position,
        ]);

        $images = [];

        foreach (['hero' => 'Pizza junto al horno', 'picante' => 'Pizza de pepperoni', 'hongos' => 'Pizza blanca de hongos'] as $file => $alt) {
            $images[] = [
                'image' => $sections->storeImage($gallery->id, $this->image('forno-sur', $file.'.jpg')),
                'alt' => $alt,
            ];
        }

        $sections->saveDraft($gallery->id, $locale, [
            'images' => $images,
            'transition' => 'fade',
            'transition_ms' => 450,
            'autoplay_seconds' => 0,
            'dot_shape' => 'square',
            'dot_size' => 12,
            'dot_active' => '#fff3d6',
            'dot_inactive' => '#843721',
        ]);
    }

    /**
     * Read a packaged demo asset through the existing upload interfaces.
     */
    protected function image(string $code, string $file): UploadedFile
    {
        return new UploadedFile(__DIR__.'/storefront-demos/'.$code.'/'.$file, $file, test: true);
    }
}
