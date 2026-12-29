@props(['name', 'label', 'options', 'value' => null, 'hint' => null, 'required' => true])
<div>
    <label for="{{ $name }}" class="mb-1.5 block font-semibold">{{ __($label) }}</label>
    <select id="{{ $name }}" name="{{ $name }}" @required($required) aria-invalid="{{ $errors->has($name) ? 'true' : 'false' }}" {{ $attributes->class('field') }}>
        @foreach ($options as $key => $text)
            <option value="{{ $key }}" @selected((string) old($name, $value) === (string) $key)>{{ __((string) $text) }}</option>
        @endforeach
    </select>
    @if ($hint)<p class="mt-1.5 text-sm text-muted">{{ __($hint) }}</p>@endif
</div>
