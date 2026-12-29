@props(['name', 'label', 'checked' => false, 'value' => 1, 'hint' => null])
<label class="flex items-start gap-3 py-1.5 cursor-pointer">
    <input type="checkbox" name="{{ $name }}" value="{{ $value }}" @checked($checked) {{ $attributes->class('check mt-0.5') }}>
    <span>{{ $label }}@if ($hint)<span class="block text-sm text-muted">{{ $hint }}</span>@endif</span>
</label>
