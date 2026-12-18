<fieldset class="mb-5">
    <legend class="text-sm font-semibold text-gray-900 dark:text-white">@lang('admin::storefront.industries')</legend>
    <p class="mb-3 text-sm text-gray-600 dark:text-gray-300">@lang('admin::storefront.industries-help')</p>
    <input type="hidden" name="configure_catalog" value="1" />

    <div class="grid gap-2 sm:grid-cols-2">
        @foreach (\Webkul\Attribute\CatalogProfiles::available() as $code => $profile)
            <label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-md border p-2 text-sm text-gray-800 dark:border-gray-700 dark:text-white">
                <input
                    class="h-4 w-4"
                    type="checkbox"
                    name="catalog_industries[]"
                    value="{{ $code }}"
                    @checked(in_array($code, (array) old('catalog_industries', old('configure_catalog') ? [] : ($channel->catalog_industries ?? [])), true))
                />
                @lang('admin::storefront.'.$code)
            </label>
        @endforeach
    </div>

    <x-admin::form.control-group.error control-name="catalog_industries" />
</fieldset>
