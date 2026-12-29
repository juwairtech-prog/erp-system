@extends('layouts.app')
@section('title', __('كشف حساب ').$supplier->name)
@section('actions')<div class="flex flex-wrap gap-3 print:hidden">@can('suppliers.manage')<a class="btn-quiet" href="{{ route('suppliers.edit', $supplier) }}">{{ __('تعديل') }}</a>@endcan<button type="button" class="btn-quiet" onclick="window.print()">{{ __('طباعة') }}</button></div>@endsection
@section('content')
@php($bal = fn ($v) => number_format(abs($v), 2).(abs($v) < 0.005 ? '' : ($v < 0 ? __(' له') : __(' عليه'))))
<p class="mb-4 text-muted">@if ($supplier->phone)<bdi dir="ltr">{{ $supplier->phone }}</bdi>@endif @if ($supplier->tax_number) {{ __('الرقم الضريبي:') }} <bdi class="num">{{ $supplier->tax_number }}</bdi>@endif</p>
<form class="mb-5 flex flex-wrap items-end gap-4 print:hidden">
    <div><label class="mb-1.5 block font-semibold" for="from">{{ __('من تاريخ') }}</label><input class="field" type="date" id="from" name="from" value="{{ $from }}"></div>
    <div><label class="mb-1.5 block font-semibold" for="to">{{ __('إلى تاريخ') }}</label><input class="field" type="date" id="to" name="to" value="{{ $to }}"></div>
    @if ($currencies->count() > 1)<div><label class="mb-1.5 block font-semibold" for="currency">{{ __('فروع العملة') }}</label><select class="field" id="currency" name="currency">@foreach ($currencies as $c)<option value="{{ $c->code }}" @selected($c->code === $currency)>{{ __($c->name) }}</option>@endforeach</select></div>@endif
    <button class="btn-quiet">{{ __('عرض') }}</button>
</form>
<div class="card overflow-x-auto mb-6"><table class="table"><thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('القيد') }}</th><th>{{ __('البيان') }}</th>@unless ($branch)<th>{{ __('الفرع') }}</th>@endunless<th>{{ __('مدين') }}</th><th>{{ __('دائن') }}</th><th>{{ __('الرصيد (') }}{{ $currency }})</th></tr></thead><tbody>
    <tr class="bg-canvas"><td colspan="{{ $branch ? 5 : 6 }}">{{ __('الرصيد الافتتاحي') }}</td><td class="num whitespace-nowrap">{{ $bal($result['opening']) }}</td></tr>
@foreach ($result['rows'] as $r)
    <tr><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ $r->date }}</bdi></td><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ $r->number }}</bdi></td><td>{{ $r->description ?: $r->entry_description }}@if ($r->currency_code !== $currency) <bdi dir="ltr" class="num text-muted">({{ number_format($r->foreign_debit + $r->foreign_credit, 2) }} {{ $r->currency_code }})</bdi>@endif</td>@unless ($branch)<td>{{ $r->branch }}</td>@endunless
    <td class="num">{{ (float) $r->debit ? number_format($r->debit, 2) : '' }}</td><td class="num">{{ (float) $r->credit ? number_format($r->credit, 2) : '' }}</td><td class="num whitespace-nowrap">{{ $bal($r->balance) }}</td></tr>
@endforeach
</tbody><tfoot><tr class="font-bold bg-canvas"><td colspan="{{ $branch ? 3 : 4 }}">{{ __('الإجمالي والرصيد الختامي') }}</td><td class="num">{{ number_format($result['rows']->sum('debit'), 2) }}</td><td class="num">{{ number_format($result['rows']->sum('credit'), 2) }}</td><td class="num whitespace-nowrap">{{ $bal($result['closing']) }}</td></tr></tfoot></table></div>
@if ($open->isNotEmpty())
<section class="card overflow-x-auto"><h2 class="px-4 pt-4 pb-2">{{ __('الفواتير المفتوحة') }}</h2><table class="table"><thead><tr><th>{{ __('الفاتورة') }}</th><th>{{ __('رقم المورد') }}</th><th>{{ __('الفرع') }}</th><th>{{ __('الاستحقاق') }}</th><th>{{ __('الإجمالي') }}</th><th>{{ __('المتبقي') }}</th></tr></thead><tbody>
@foreach ($open as $d)<tr><td>@can('purchases.view')<a class="link num whitespace-nowrap" href="{{ route('purchase-invoices.show', $d) }}"><bdi dir="ltr">{{ $d->number }}</bdi></a>@else<bdi dir="ltr">{{ $d->number }}</bdi>@endcan</td><td><bdi>{{ $d->supplier_number }}</bdi></td><td>{{ $d->branch->name }}</td><td class="{{ $d->due() > 0 && $d->due_date->isPast() && ! $d->due_date->isToday() ? 'text-red-700 font-semibold' : '' }}"><bdi dir="ltr" class="num">{{ $d->due_date->format('Y-m-d') }}</bdi></td><td class="num">@money($d->total)</td><td class="num font-semibold"><bdi dir="ltr">@money($d->due()) {{ $d->currency_code }}</bdi></td></tr>@endforeach
</tbody></table></section>
@endif
@endsection
