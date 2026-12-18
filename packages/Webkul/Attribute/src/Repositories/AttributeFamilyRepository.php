<?php

namespace Webkul\Attribute\Repositories;

use Illuminate\Container\Container;
use Illuminate\Support\Str;
use Webkul\Attribute\Contracts\AttributeFamily;
use Webkul\Core\Eloquent\Repository;

class AttributeFamilyRepository extends Repository
{
    /**
     * Create a new repository instance.
     *
     * @return void
     */
    public function __construct(
        protected AttributeRepository $attributeRepository,
        protected AttributeGroupRepository $attributeGroupRepository,
        Container $container
    ) {
        parent::__construct($container);
    }

    /**
     * Specify the model class name.
     */
    public function model(): string
    {
        return AttributeFamily::class;
    }

    /**
     * Create an attribute family with its groups and their attributes.
     *
     * @return AttributeFamily
     */
    public function create(array $data)
    {
        $attributeGroups = $data['attribute_groups'] ?? [];

        unset($data['attribute_groups']);

        $family = parent::create($data);

        foreach ($attributeGroups as $group) {
            $customAttributes = $group['custom_attributes'] ?? [];

            unset($group['custom_attributes']);

            $attributeGroup = $family->attribute_groups()->create($group);

            foreach ($customAttributes as $key => $attribute) {
                $attributeModel = isset($attribute['id'])
                    ? $this->attributeRepository->find($attribute['id'])
                    : $this->attributeRepository->findOneByField('code', $attribute['code']);

                $attributeGroup->custom_attributes()->save($attributeModel, ['position' => $key + 1]);
            }
        }

        return $family;
    }

    /**
     * Provision missing families once, serializing shared catalog changes on the default family.
     */
    public function provisionProfiles(array $profiles): void
    {
        if (! $profiles) {
            return;
        }

        $default = $this->model->newQuery()->where('code', 'default')->lockForUpdate()->firstOrFail();
        $existing = $this->model->newQuery()->whereIn('code', array_keys($profiles))->lockForUpdate()->pluck('code');
        $missing = array_diff_key($profiles, array_flip($existing->all()));

        if (! $missing) {
            return;
        }

        $default->load('attribute_groups.custom_attributes');
        $codes = collect($missing)->pluck('attributes')->flatten()->unique();
        $attributes = $this->attributeRepository->findWhereIn('code', $codes->all())->keyBy('code');

        foreach ($missing as $code => $profile) {
            $family = $this->create(['code' => $code, 'name' => $profile['name']]);

            foreach ($default->attribute_groups as $source) {
                $group = $family->attribute_groups()->create($source->only(['code', 'admin_name', 'column', 'position', 'is_user_defined']));
                $links = [];

                foreach ($source->custom_attributes as $attribute) {
                    if (! $attribute->is_user_defined || in_array($attribute->code, ['cost', 'meta_description', 'length', 'width', 'height'], true)) {
                        $links[$attribute->id] = ['position' => $attribute->pivot->position];
                    }
                }

                if ($source->code === 'general') {
                    foreach ($profile['attributes'] as $position => $key) {
                        if (! $attributes->has($key)) {
                            $attributes->put($key, $this->attributeRepository->create([
                                'code' => $key,
                                'admin_name' => trans('admin::storefront.'.str_replace('_', '-', $key)),
                                'type' => 'text',
                                'is_visible_on_front' => true,
                                'is_comparable' => true,
                                'is_user_defined' => true,
                            ]));
                        }

                        $links[$attributes->get($key)->id] = ['position' => $source->custom_attributes->count() + $position + 1];
                    }
                }

                $group->custom_attributes()->attach($links);
            }
        }
    }

    /**
     * Update an attribute family, replacing the groups and attributes it holds.
     *
     * @param  int  $id
     * @return AttributeFamily
     */
    public function update(array $data, $id)
    {
        $family = parent::update($data, $id);

        $previousAttributeGroupIds = $family->attribute_groups()->pluck('id');

        foreach ($data['attribute_groups'] ?? [] as $attributeGroupId => $attributeGroupInputs) {
            if (Str::contains($attributeGroupId, 'group_')) {
                $attributeGroup = $family->attribute_groups()->create($attributeGroupInputs);

                if (empty($attributeGroupInputs['custom_attributes'])) {
                    continue;
                }

                foreach ($attributeGroupInputs['custom_attributes'] as $attributeInputs) {
                    $attribute = $this->attributeRepository->find($attributeInputs['id']);

                    $attributeGroup->custom_attributes()->save($attribute, [
                        'position' => $attributeInputs['position'],
                    ]);
                }
            } else {
                if (is_numeric($index = $previousAttributeGroupIds->search($attributeGroupId))) {
                    $previousAttributeGroupIds->forget($index);
                }

                $attributeGroup = $this->attributeGroupRepository->update($attributeGroupInputs, $attributeGroupId);

                $previousAttributeIds = $attributeGroup->custom_attributes()->get()->pluck('id');

                foreach ($attributeGroupInputs['custom_attributes'] ?? [] as $attributeInputs) {
                    if (is_numeric($index = $previousAttributeIds->search($attributeInputs['id']))) {
                        $previousAttributeIds->forget($index);

                        $attributeGroup->custom_attributes()->updateExistingPivot($attributeInputs['id'], [
                            'position' => $attributeInputs['position'],
                        ]);
                    } else {
                        $attribute = $this->attributeRepository->find($attributeInputs['id']);

                        $attributeGroup->custom_attributes()->save($attribute, [
                            'position' => $attributeInputs['position'],
                        ]);
                    }
                }

                if ($previousAttributeIds->count()) {
                    $attributeGroup->custom_attributes()->detach($previousAttributeIds);
                }
            }
        }

        foreach ($previousAttributeGroupIds as $attributeGroupId) {
            $this->attributeGroupRepository->delete($attributeGroupId);
        }

        return $family;
    }

    /**
     * The id and name of every attribute family, for a select control.
     *
     * @return array
     */
    public function getPartial()
    {
        $attributeFamilies = $this->model->all();

        $trimmed = [];

        foreach ($attributeFamilies as $key => $attributeFamily) {
            if (
                $attributeFamily->name != null
                || $attributeFamily->name != ''
            ) {
                $trimmed[$key] = [
                    'id' => $attributeFamily->id,
                    'code' => $attributeFamily->code,
                    'name' => $attributeFamily->name,
                ];
            }
        }

        return $trimmed;
    }

    /**
     * Get all the comparable attributes which belongs to attribute family.
     */
    public function getComparableAttributesBelongsToFamily()
    {
        return $this->attributeRepository->getModel()->newQuery()
            ->with(['options', 'options.translations'])
            ->join('attribute_group_mappings', 'attribute_group_mappings.attribute_id', '=', 'attributes.id')
            ->select('attributes.*')
            ->where('attributes.is_comparable', 1)
            ->whereNotIn('code', ['name', 'price'])
            ->distinct()
            ->get();
    }
}
