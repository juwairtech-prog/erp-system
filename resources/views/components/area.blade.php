@props(['name', 'label', 'value' => null, 'hint' => null, 'required' => false, 'rows' => 5])
<div>
    <label for="{{ $name }}" class="mb-1.5 block font-semibold">{{ __($label) }}@unless ($required)<span class="font-normal text-muted"> {{ __('(اختياري)') }}</span>@endunless</label>
    <textarea id="{{ $name }}" name="{{ $name }}" rows="{{ $rows }}" @required($required) aria-invalid="{{ $errors->has($name) ? 'true' : 'false' }}" {{ $attributes->class('field py-2 leading-relaxed') }}>{{ old($name, $value) }}</textarea>
    @if ($hint)<p class="mt-1.5 text-sm text-muted">{{ __($hint) }}</p>@endif
</div>
