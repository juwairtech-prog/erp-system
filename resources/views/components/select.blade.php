@props(['name', 'label', 'options', 'value' => null, 'hint' => null])
<div>
    <label for="{{ $name }}" class="mb-1.5 block font-semibold">{{ $label }}</label>
    <select id="{{ $name }}" name="{{ $name }}" required aria-invalid="{{ $errors->has($name) ? 'true' : 'false' }}" {{ $attributes->class('field') }}>
        @foreach ($options as $key => $text)
            <option value="{{ $key }}" @selected((string) old($name, $value) === (string) $key)>{{ $text }}</option>
        @endforeach
    </select>
    @if ($hint)<p class="mt-1.5 text-sm text-muted">{{ $hint }}</p>@endif
</div>
