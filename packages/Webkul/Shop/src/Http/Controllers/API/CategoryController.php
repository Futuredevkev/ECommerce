<?php

namespace Webkul\Shop\Http\Controllers\API;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Webkul\Attribute\CatalogProfiles;
use Webkul\Attribute\Enums\AttributeTypeEnum;
use Webkul\Attribute\Repositories\AttributeRepository;
use Webkul\Category\Contracts\Category;
use Webkul\Category\Repositories\CategoryRepository;
use Webkul\Product\Enums\SearchContextEnum;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\Shop\Helpers\CatalogApiCache;
use Webkul\Shop\Http\Resources\AttributeOptionResource;
use Webkul\Shop\Http\Resources\AttributeResource;
use Webkul\Shop\Http\Resources\CategoryResource;
use Webkul\Shop\Http\Resources\CategoryTreeResource;

class CategoryController extends APIController
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected AttributeRepository $attributeRepository,
        protected CategoryRepository $categoryRepository,
        protected ProductRepository $productRepository,
        protected CatalogApiCache $catalogApiCache
    ) {}

    /**
     * Get all categories.
     */
    public function index(): JsonResponse
    {
        /**
         * These are the default parameters. By default, only the enabled category
         * will be shown in the current locale.
         */
        $defaultParams = [
            'status' => 1,
            'locale' => app()->getLocale(),
        ];

        /**
         * Category listings are cached per catalog version, so repeated
         * storefront visits skip the database entirely.
         */
        $data = $this->catalogApiCache->remember('categories', request()->all(), function () use ($defaultParams) {
            $categories = $this->categoryRepository->getAll(array_merge($defaultParams, request()->all()));

            return CategoryResource::collection($categories)
                ->response()
                ->getData(true);
        });

        return response()->json($data)->withHeaders($this->catalogCacheHeaders());
    }

    /**
     * Get all categories in tree format.
     */
    public function tree(): JsonResource
    {
        $categories = $this->categoryRepository->getVisibleCategoryTree(core()->getCurrentChannel()->root_category_id);

        return CategoryTreeResource::collection($categories);
    }

    /**
     * Get filterable attributes for category.
     */
    public function getAttributes(): JsonResource
    {
        $categoryId = request('category_id');
        $category = filled($categoryId) ? $this->findStorefrontCategory($categoryId) : null;

        if ($category?->filterableAttributes->isNotEmpty()) {
            return AttributeResource::collection($category->filterableAttributes);
        }

        $root = core()->getCurrentChannel()->root_category;

        if ($root?->filterableAttributes->isNotEmpty()) {
            return AttributeResource::collection($root->filterableAttributes);
        }

        return AttributeResource::collection(
            CatalogProfiles::filters(core()->getCurrentChannel(), $category?->id)
            ?? $category?->filterableAttributes
            ?? $this->attributeRepository->getFilterableAttributes()
        );
    }

    /**
     * Get attribute options with pagination and search.
     */
    public function getAttributeOptions(int $attributeId): mixed
    {
        $attribute = $this->attributeRepository->findOrFail($attributeId);

        if ($attribute->type === AttributeTypeEnum::BOOLEAN->value) {
            return new JsonResponse([
                'data' => AttributeTypeEnum::getBooleanOptions(),
            ]);
        }

        $query = $attribute->options()
            ->with([
                'translation' => fn ($query) => $query->where('locale', app()->getLocale()),
            ]);

        if ($search = request('search')) {
            $query->where(function ($query) use ($search) {
                $query->whereHas('translation', fn ($query) => $query->where('label', db_grammar()->caseInsensitiveLike(), "%{$search}%"))
                    ->orWhere('admin_name', db_grammar()->caseInsensitiveLike(), "%{$search}%");
            });
        }

        $query->orderBy('sort_order');

        return AttributeOptionResource::collection($query->paginate());
    }

    /**
     * Get product maximum price.
     */
    public function getProductMaxPrice($categoryId = null): JsonResource
    {
        $category = $categoryId === null ? null : $this->findStorefrontCategory($categoryId);

        $maxPrice = $this->productRepository
            ->setSearchContext(SearchContextEnum::STOREFRONT)
            ->getMaxPrice([
                'category_id' => $category?->id,
                'attribute_code' => request('attribute_code', 'price'),
            ]);

        return new JsonResource([
            'max_price' => core()->convertPrice($maxPrice),
        ]);
    }

    /**
     * Resolve a visible category within the active storefront channel.
     */
    protected function findStorefrontCategory(mixed $id): Category
    {
        abort_unless(
            is_scalar($id)
            && ctype_digit((string) $id),
            404
        );

        $category = $this->categoryRepository->findOrFail($id);

        abort_unless(
            $category->status
            && $category->isAvailableInChannel(),
            404
        );

        return $category;
    }
}
