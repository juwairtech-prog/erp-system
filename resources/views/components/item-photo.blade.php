@props(['item'])
@if ($item->photo_id)<img src="{{ $item->photoUrl() }}" alt="{{ __('صورة :v1', ['v1' => $item->name]) }}" loading="lazy" {{ $attributes->class('rounded-md border border-line bg-white object-contain') }}>@endif
