<?php

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Category\Models\Category;
use Webkul\Category\Models\CategoryTranslation;
use Webkul\Category\Repositories\CategoryRepository;
use Webkul\Core\Models\Channel;
use Webkul\Customer\Repositories\CustomerRepository;
use Webkul\Product\Helpers\Toolbar;
use Webkul\Product\Models\Product;

use function Pest\Laravel\getJson;

/**
 * Create a category with a translation in the current locale.
 */
function createTestCategory(): Category
{
    return Category::factory()
        ->has(CategoryTranslation::factory(), 'translations')
        ->create();
}

/**
 * Create products in the category, named "<prefix> a", "<prefix> b", ... with the given prices and created a day apart.
 */
function createCategoryProducts(Category $category, array $prices = [100, 200, 300]): Collection
{
    $prefix = Str::lower(Str::random(8));

    $count = count($prices);

    return collect($prices)->map(function (float $price, int $index) use ($category, $prefix, $count) {
        $product = test()->createSimpleProduct([
            'name' => ['text_value' => $prefix.' '.chr(ord('a') + $index), 'locale' => app()->getLocale()],
            'price' => ['float_value' => $price],
        ]);

        $product->categories()->sync([$category->id]);

        Product::query()->whereKey($product->id)->update(['created_at' => now()->subDays($count - $index)]);

        return $product->fresh();
    });
}

/**
 * The ids of the products the storefront lists for the category in the given sort order.
 */
function listedProductIds(Category $category, string $sort): array
{
    return collect(getJson(route('shop.api.products.index', ['category_id' => $category->id, 'sort' => $sort]))
        ->assertOk()
        ->json('data'))
        ->pluck('id')
        ->all();
}

// ============================================================================
// Listing
// ============================================================================

it('uses the channel root filters for search and lets a category override them', function () {
    $root = createTestCategory();
    $child = Category::factory()->create(['parent_id' => $root->id]);
    $channel = core()->getCurrentChannel();
    $channel->root_category_id = $root->id;
    $channel->setRelation('root_category', $root->fresh());
    $attributes = app(AttributeRepository::class);
    $categories = app(CategoryRepository::class);

    $categories->setFilterableAttributes($root->id, [$attributes->findOneByField('code', 'price')->id]);

    getJson(route('shop.api.categories.attributes'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.code', 'price');

    getJson(route('shop.api.categories.attributes', ['category_id' => $child->id]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.code', 'price');

    $categories->setFilterableAttributes($child->id, [$attributes->findOneByField('code', 'color')->id]);

    getJson(route('shop.api.categories.attributes', ['category_id' => $child->id]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.code', 'color');
});

it('bounds the price facet to the channel and rejects categories outside its tree', function () {
    $channel = core()->getCurrentChannel();
    $category = Category::factory()->create(['parent_id' => $channel->root_category_id]);
    $outside = Category::factory()->create(['parent_id' => null]);
    $other = Channel::factory()->create(['root_category_id' => $outside->id]);
    $price = 9326.50;
    $product = createCategoryProducts($category, [$price])->sole();
    $product->channels()->syncWithoutDetaching([$other->id]);
    $product->price_indices()->updateOrCreate([
        'customer_group_id' => app(CustomerRepository::class)->getCurrentGroup()->id,
        'channel_id' => $other->id,
    ], [
        'min_price' => $price * 2,
        'regular_min_price' => $price * 2,
    ]);

    expect(getJson(route('shop.api.categories.max_price', $category->id))
        ->assertOk()
        ->json('data.max_price'))->toBePrice($price);

    getJson(route('shop.api.categories.max_price', $outside->id))->assertNotFound();
    getJson(route('shop.api.categories.attributes', ['category_id' => $outside->id]))->assertNotFound();
});

it('should list carousel categories for multiple parents encoded as an array', function () {
    $parents = [createTestCategory()->id, createTestCategory()->id];
    $children = collect($parents)->map(fn ($parent) => Category::factory()
        ->has(CategoryTranslation::factory(), 'translations')
        ->create(['parent_id' => $parent])->id);

    $other = createTestCategory();
    $data = getJson(route('shop.api.categories.index', ['parent_id' => $parents]))
        ->assertOk()
        ->json('data');

    expect(collect($data)->pluck('id')->sort()->values()->all())->toBe($children->sort()->values()->all())
        ->not->toContain($other->id);
});

it('should list the products of a category', function () {
    $category = createTestCategory();

    $product = $this->createSimpleProduct();

    $product->categories()->sync([$category->id]);

    getJson(route('shop.api.products.index', ['category_id' => $category->id]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $product->id);
});

it('should leave out the products of other categories', function () {
    $category = createTestCategory();

    $product = $this->createSimpleProduct();

    $product->categories()->sync([createTestCategory()->id]);

    getJson(route('shop.api.products.index', ['category_id' => $category->id]))
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

// ============================================================================
// Sorting
// ============================================================================

it('should sort the products of a category by name', function () {
    $category = createTestCategory();

    $products = createCategoryProducts($category);

    expect(listedProductIds($category, 'name-asc'))->toBe($products->pluck('id')->all())
        ->and(listedProductIds($category, 'name-desc'))->toBe($products->pluck('id')->reverse()->values()->all());
});

it('should sort the products of a category by the date they were created', function () {
    $category = createTestCategory();

    $products = createCategoryProducts($category);

    expect(listedProductIds($category, 'created_at-asc'))->toBe($products->pluck('id')->all())
        ->and(listedProductIds($category, 'created_at-desc'))->toBe($products->pluck('id')->reverse()->values()->all());
});

it('should sort the products of a category by price', function () {
    $category = createTestCategory();

    $products = createCategoryProducts($category, [300, 100, 200]);

    $byPrice = $products->sortBy(fn (Product $product) => $product->getTypeInstance()->getMinimalPrice())->pluck('id');

    expect(listedProductIds($category, 'price-asc'))->toBe($byPrice->values()->all())
        ->and(listedProductIds($category, 'price-desc'))->toBe($byPrice->reverse()->values()->all());
});

// ============================================================================
// Booking Products
// ============================================================================

it('should read the bookings of a whole listing in one query', function () {
    $category = Category::factory()->create(['status' => 1, 'parent_id' => core()->getCurrentChannel()->root_category_id]);

    foreach (range(1, 4) as $number) {
        $this->createProduct('booking')->categories()->sync([$category->id]);
    }

    DB::enableQueryLog();

    getJson(route('shop.api.products.index', ['category_id' => $category->id]))->assertOk()->assertJsonCount(4, 'data');

    expect(collect(DB::getQueryLog())->filter(fn ($query) => str_contains($query['query'], 'from '.DB::getQueryGrammar()->wrapTable('booking_products'))))->toHaveCount(1);
});

// ============================================================================
// Default Order
// ============================================================================

it('should list the latest products first until the store chooses an order', function () {
    expect(app(Toolbar::class)->getDefaultOrder()['value'])->toBe('created_at-desc');
});

it('should respect the order the store chose', function () {
    $this->setConfig('catalog.products.storefront.sort_by', 'price-desc');

    expect(app(Toolbar::class)->getDefaultOrder()['value'])->toBe('price-desc');
});
