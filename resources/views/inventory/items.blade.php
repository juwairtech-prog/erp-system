@extends('layouts.app')
@section('title', __('الأصناف'))
@section('actions')@can('items.manage')<a class="btn" href="{{ route('items.create') }}">{{ __('إضافة صنف') }}</a>@endcan @endsection
@section('content')
<form class="mb-5 flex flex-wrap items-end gap-4">
    <div class="grow max-w-md"><label class="mb-1.5 block font-semibold" for="q">{{ __('بحث') }}</label><input class="field" type="search" id="q" name="q" value="{{ request('q') }}" placeholder="{{ __('الاسم أو الرقم أو السيارة') }}"></div>
    <div><label class="mb-1.5 block font-semibold" for="category_id">{{ __('التصنيف') }}</label><select class="field" id="category_id" name="category_id"><option value="">{{ __('الكل') }}</option>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected(request('category_id') == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
    <x-check name="low" label="تحت حد الطلب فقط" :checked="request()->boolean('low')" />
    <button class="btn-quiet">{{ __('بحث') }}</button>
</form>
<div class="card overflow-x-auto"><table class="table">
    <thead><tr><th>{{ __('الرمز') }}</th><th>{{ __('الصنف') }}</th><th>{{ __('العلامة') }}</th><th>{{ __('التصنيف') }}</th><th>{{ __('الرصيد') }}</th><th>{{ __('حد الطلب') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
    <tbody>
    @forelse ($items as $i)
        <tr><td class="whitespace-nowrap"><a class="link" href="{{ route('items.show', $i) }}"><bdi>{{ $i->code }}</bdi></a></td><td class="font-semibold"><span class="flex items-center gap-3"><x-item-photo :item="$i" class="size-10 shrink-0" />{{ $i->name }}</span></td><td>{{ $i->brand }}</td><td>{{ $i->category?->name }}</td>
        <td class="whitespace-nowrap {{ $i->reorder_level > 0 && $i->stock <= $i->reorder_level ? 'text-red-700 font-semibold' : '' }}"><span class="num">@qty($i->stock)</span> {{ __($i->unit->name) }}</td><td class="num">{{ $i->reorder_level > 0 ? (float) $i->reorder_level : '' }}</td><td><x-status :active="$i->is_active" /></td></tr>
    @empty
        <tr><td colspan="7" class="text-muted">{{ __('لا توجد أصناف مطابقة.') }}</td></tr>
    @endforelse
    </tbody>
</table></div>
{{ $items->links() }}
@endsection
