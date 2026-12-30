@props(['employee' => null, 'user' => null])
@php($person = $employee ?? $user?->employee)
@php($name = $user?->name ?? $person?->name ?? '')
@if ($person?->photo_id)<img src="{{ $person->photoUrl() }}" alt="" loading="lazy" {{ $attributes->class('avatar object-cover object-[50%_20%]') }}>@else<span aria-hidden="true" {{ $attributes->class('avatar grid place-items-center bg-slate-200 font-semibold text-heading') }}>{{ mb_substr($name, 0, 1) }}</span>@endif
