<?php

namespace Webkul\Attribute\Repositories;

use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Webkul\Attribute\Contracts\Attribute;
use Webkul\Attribute\Contracts\AttributeFamily;
use Webkul\Attribute\Enums\AttributeTypeEnum;
use Webkul\Core\Eloquent\Repository;

class AttributeRepository extends Repository
{
    /**
     * Attributes.
     *
     * @var array
     */
    protected $attributes = [];

    /**
     * Create a new repository instance.
     *
     * @return void
     */
    public function __construct(
        protected AttributeOptionRepository $attributeOptionRepository,
        Container $container
    ) {
        parent::__construct($container);
    }

    /**
     * Specify model class name.
     */
    public function model(): string
    {
        return Attribute::class;
    }

    /**
     * Create attribute.
     *
     * @return Attribute
     */
    public function create(array $data)
    {
        $data = $this->applyAttributeTypeRules($data);

        $options = $data['options'] ?? [];

        unset($data['options']);

        $attribute = $this->model->create($data);

        if (in_array($attribute->type, [
            AttributeTypeEnum::CHECKBOX->value,
            AttributeTypeEnum::SELECT->value,
            AttributeTypeEnum::MULTISELECT->value,
        ])) {
            foreach ($options as $optionInputs) {
                $this->attributeOptionRepository->create(array_merge([
                    'attribute_id' => $attribute->id,
                ], $optionInputs));
            }
        }

        return $attribute;
    }

    /**
     * Update attribute.
     *
     * @param  int  $id
     * @return Attribute
     */
    public function update(array $data, $id)
    {
        $data = $this->applyAttributeTypeRules($data);

        $attribute = $this->find($id);

        $attribute->update($data);

        if (! in_array($attribute->type, [
            AttributeTypeEnum::CHECKBOX->value,
            AttributeTypeEnum::SELECT->value,
            AttributeTypeEnum::MULTISELECT->value,
        ])) {
            return $attribute;
        }

        if (! isset($data['options'])) {
            return $attribute;
        }

        foreach ($data['options'] as $optionId => $optionInputs) {
            $isNew = $optionInputs['isNew'] == 'true';

            if ($isNew) {
                $this->attributeOptionRepository->create(array_merge([
                    'attribute_id' => $attribute->id,
                ], $optionInputs));
            } else {
                $isDelete = $optionInputs['isDelete'] == 'true';

                if ($isDelete) {
                    $this->attributeOptionRepository->delete($optionId);
                } else {
                    $this->attributeOptionRepository->update($optionInputs, $optionId);
                }
            }
        }

        return $attribute;
    }

    /**
     * Apply attribute type rules to the given data.
     *
     * Configurable attributes cannot vary per channel or locale. Attribute
     * types that don't support filtering are forced to non-filterable.
     * Option-based types don't use per-locale values.
     *
     * @param  array  $data
     * @return array
     */
    public function applyAttributeTypeRules($data)
    {
        if (! empty($data['is_configurable'])) {
            $data['value_per_channel'] = false;
            $data['value_per_locale'] = false;
        }

        if (! in_array($data['type'], [
            AttributeTypeEnum::PRICE->value,
            AttributeTypeEnum::CHECKBOX->value,
            AttributeTypeEnum::SELECT->value,
            AttributeTypeEnum::MULTISELECT->value,
            AttributeTypeEnum::BOOLEAN->value,
        ])) {
            $data['is_filterable'] = false;
        }

        if (in_array($data['type'], [
            AttributeTypeEnum::CHECKBOX->value,
            AttributeTypeEnum::SELECT->value,
            AttributeTypeEnum::MULTISELECT->value,
            AttributeTypeEnum::BOOLEAN->value,
        ])) {
            unset($data['value_per_locale']);
        }

        return $data;
    }

    /**
     * Restrict automatic filters to the channel families represented in this category.
     */
    public function profileFilters(array $families, int $channelId, ?int $categoryId): \Illuminate\Support\Collection
    {
        $ids = fn ($query) => $query->select('attribute_families.id')->from('attribute_families')
            ->whereIn('attribute_families.code', $families);

        if ($categoryId && count($families) > 1) {
            $present = DB::table('product_categories as categories')
                ->join('product_channels as channels', 'channels.product_id', '=', 'categories.product_id')
                ->join('products', 'products.id', '=', 'categories.product_id')
                ->join('attribute_families', 'attribute_families.id', '=', 'products.attribute_family_id')
                ->where('categories.category_id', $categoryId)
                ->where('channels.channel_id', $channelId)
                ->whereIn('attribute_families.code', $families)
                ->distinct()->pluck('attribute_families.id');

            if ($present->isNotEmpty()) {
                $ids = $present;
            }
        }

        return $this->model->newQuery()->where('is_filterable', true)
            ->whereIn('id', fn ($query) => $query->select('attribute_id')->from('attribute_group_mappings')
                ->join('attribute_groups', 'attribute_groups.id', '=', 'attribute_group_mappings.attribute_group_id')
                ->whereIn('attribute_groups.attribute_family_id', $ids))
            ->orderBy('position')->orderBy('id')->get();
    }

    /**
     * Get filter attributes.
     *
     * @return array
     */
    public function getFilterableAttributes()
    {
        return $this->model->where('is_filterable', 1)->get();
    }

    /**
     * Get product default attributes.
     *
     * @param  array  $codes
     * @return Collection
     */
    public function getProductDefaultAttributes($codes = null)
    {
        $attributeColumns = [
            'id',
            'code',
            'value_per_channel',
            'value_per_locale',
            'type',
            'is_filterable',
            'is_configurable',
        ];

        if (
            ! is_array($codes)
            && ! $codes
        ) {
            return $this->findWhereIn('code', [
                'name',
                'description',
                'short_description',
                'url_key',
                'price',
                'special_price',
                'special_price_from',
                'special_price_to',
                'status',
            ], $attributeColumns);
        }

        if (in_array('*', $codes)) {
            return $this->all($attributeColumns);
        }

        return $this->findWhereIn('code', $codes, $attributeColumns);
    }

    /**
     * Get family attributes.
     *
     * @param  AttributeFamily  $attributeFamily
     * @return Attribute
     */
    public function getFamilyAttributes($attributeFamily)
    {
        if (array_key_exists($attributeFamily->id, $this->attributes)) {
            return $this->attributes[$attributeFamily->id];
        }

        return $this->attributes[$attributeFamily->id] = $attributeFamily->custom_attributes;
    }

    /**
     * Get partials.
     *
     * @return array
     */
    public function getPartial()
    {
        $attributes = $this->model->all();

        $trimmed = [];

        foreach ($attributes as $attribute) {
            if (
                $attribute->code != 'tax_category_id'
                && (
                    in_array($attribute->type, [
                        AttributeTypeEnum::SELECT->value,
                        AttributeTypeEnum::MULTISELECT->value,
                    ])
                    || $attribute->code == 'sku'
                )
            ) {
                array_push($trimmed, [
                    'id' => $attribute->id,
                    'name' => $attribute->admin_name,
                    'type' => $attribute->type,
                    'code' => $attribute->code,
                    'options' => $attribute->options,
                ]);
            }
        }

        return $trimmed;
    }
}
