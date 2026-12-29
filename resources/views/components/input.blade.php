@props(['name', 'label', 'value' => null, 'type' => 'text', 'hint' => null, 'required' => false])
<div>
    <label for="{{ $name }}" class="mb-1.5 block font-semibold">{{ __($label) }}@unless ($required || $type === 'password')<span class="font-normal text-muted"> {{ __('(اختياري)') }}</span>@endunless</label>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" value="{{ $type === 'password' ? '' : old($name, $value) }}" @required($required) aria-invalid="{{ $errors->has($name) ? 'true' : 'false' }}" @if ($hint) aria-describedby="{{ $name }}-hint" @endif {{ $attributes->class('field') }}>
    @if ($hint)<p id="{{ $name }}-hint" class="mt-1.5 text-sm text-muted">{{ __($hint) }}</p>@endif
</div>
