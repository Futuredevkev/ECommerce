<x-admin::form.control-group>
    <x-admin::form.control-group.label>
        @lang('admin::app.settings.channels.'.$form.'.timezone')
    </x-admin::form.control-group.label>

    <x-admin::form.control-group.control
        type="select"
        id="timezone"
        name="timezone"
        :value="old('timezone', $timezone ?? '')"
        :label="trans('admin::app.settings.channels.'.$form.'.timezone')"
    >
        <option value="">@lang('admin::app.settings.channels.'.$form.'.timezone-default', ['timezone' => config('app.timezone')])</option>

        @foreach (timezone_identifiers_list() as $identifier)
            <option value="{{ $identifier }}">{{ $identifier }}</option>
        @endforeach
    </x-admin::form.control-group.control>

    <x-admin::form.control-group.error control-name="timezone" />
</x-admin::form.control-group>
