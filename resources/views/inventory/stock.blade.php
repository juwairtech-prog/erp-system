@extends('layouts.app')
@section('title', __('أرصدة المخزون'))
@section('actions')<button type="button" class="btn-quiet print:hidden" onclick="window.print()">{{ __('طباعة') }}</button>@endsection
@section('content')
@if ($check !== null && $check->isNotEmpty())
<section class="card overflow-x-auto mb-6"><h2 class="px-4 pt-4 pb-2">{{ __('مطابقة المخزون مع الحسابات') }}</h2><table class="table"><thead><tr><th>{{ __('الفرع') }}</th><th>{{ __('قيمة المخزون') }}</th><th>{{ __('رصيد حساب المخزون') }}</th><th>{{ __('النتيجة') }}</th></tr></thead><tbody>
@foreach ($check as $c)<tr><td class="font-semibold">{{ $c->name }}</td><td class="num whitespace-nowrap">@money($c->value) {{ $c->currency_code }}</td><td class="num whitespace-nowrap">@money($c->ledger) {{ $c->currency_code }}</td>
<td class="font-semibold {{ abs($c->value - $c->ledger) < 0.005 ? 'text-teal-800' : 'text-red-700' }}">@if (abs($c->value - $c->ledger) < 0.005) {{ __('مطابق') }} @else {{ __('الفرق:') }} <span class="num">@money(abs($c->value - $c->ledger))</span> @endif</td></tr>@endforeach
</tbody></table></section>
@endif
<form class="mb-5 flex flex-wrap items-end gap-4 print:hidden">
    <div class="grow max-w-md"><label class="mb-1.5 block font-semibold" for="q">{{ __('بحث') }}</label><input class="field" type="search" id="q" name="q" value="{{ request('q') }}" placeholder="{{ __('الاسم أو الرقم أو السيارة') }}"></div>
    <div><label class="mb-1.5 block font-semibold" for="warehouse_id">{{ __('المستودع') }}</label><select class="field" id="warehouse_id" name="warehouse_id"><option value="">{{ __('الكل') }}</option>@foreach ($warehouses as $w)<option value="{{ $w->id }}" @selected(request('warehouse_id') == $w->id)>{{ $w->branch->name }} - {{ __($w->name) }}</option>@endforeach</select></div>
    <button class="btn-quiet">{{ __('بحث') }}</button>
</form>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرمز') }}</th><th>{{ __('الصنف') }}</th><th>{{ __('الفرع') }}</th><th>{{ __('المستودع') }}</th><th>{{ __('الكمية') }}</th>@can('inventory.cost')<th>{{ __('متوسط التكلفة') }}</th><th>{{ __('القيمة') }}</th>@endcan</tr></thead><tbody>
@forelse ($balances as $b)
    <tr><td class="whitespace-nowrap"><a class="link" href="{{ route('items.show', $b->item) }}"><bdi>{{ $b->item->code }}</bdi></a></td><td>{{ $b->item->name }}</td><td>{{ $b->warehouse->branch->name }}</td><td>{{ __($b->warehouse->name) }}</td><td class="whitespace-nowrap"><span class="num font-semibold">@qty($b->quantity)</span> {{ __($b->item->unit->name) }}</td>
    @can('inventory.cost')<td class="num">@money($b->value / $b->quantity)</td><td class="num whitespace-nowrap">@money($b->value) {{ $b->warehouse->branch->currency_code }}</td>@endcan</tr>
@empty
    <tr><td colspan="7" class="text-muted">{{ __('لا يوجد رصيد مطابق.') }}</td></tr>
@endforelse
</tbody></table></div>
{{ $balances->links() }}
@endsection
