@props(['active'])
<span class="{{ $active ? 'text-teal-800' : 'text-red-700' }} font-semibold">{{ $active ? __('نشط') : __('موقوف') }}</span>
