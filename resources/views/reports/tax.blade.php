@extends('layouts.app')
@section('title', __('تقرير الضريبة'))
@section('content')
@include('reports.filters')
<p class="mb-4">{{ $branch ? $branch->name : __('كل الفروع') }}{{ __('، من') }} <bdi dir="ltr" class="num">{{ $from }}</bdi> {{ __('إلى') }} <bdi dir="ltr" class="num">{{ $to }}</bdi>{{ __('. راجعه مع محاسبك قبل تقديم الإقرار.') }}</p>
@php($titles = ['sales' => __('المبيعات'), 'sales_returns' => __('مرتجعات البيع'), 'purchases' => __('المشتريات'), 'purchase_returns' => __('مرتجعات الشراء'), 'costs' => __('مصاريف الشراء')])
@php($codes = collect($sections)->flatten(1)->pluck('currency_code')->merge($ledger->keys())->unique())
@forelse ($codes as $code)
@php($of = fn ($k, $f) => (float) $sections[$k]->where('currency_code', $code)->sum($f))
@php($out = $of('sales', 'tax') - $of('sales_returns', 'tax'))
@php($in = $of('purchases', 'tax') - $of('purchase_returns', 'tax') + $of('costs', 'tax'))
@php($l = $ledger->get($code))
<section class="card overflow-x-auto mb-6"><h2 class="px-4 pt-4 pb-2">{{ $code }}</h2><table class="table"><thead><tr><th>{{ __('البند') }}</th><th>{{ __('النسبة') }}</th><th>{{ __('المبلغ قبل الضريبة') }}</th><th>{{ __('الضريبة') }}</th></tr></thead><tbody>
@foreach ($sections as $k => $rows)@foreach ($rows->where('currency_code', $code)->sortByDesc('rate') as $r)
<tr><td>{{ $titles[$k] }}</td><td class="num"><bdi dir="ltr">{{ $r->rate === null ? '' : (float) $r->rate.'%' }}</bdi></td><td class="num"><bdi dir="ltr">{{ str_ends_with($k, 'returns') ? '-' : '' }}@money($r->net)</bdi></td><td class="num"><bdi dir="ltr">{{ str_ends_with($k, 'returns') && $r->tax > 0 ? '-' : '' }}@money($r->tax)</bdi></td></tr>
@endforeach @endforeach
<tr class="font-semibold"><td colspan="3">{{ __('ضريبة المبيعات') }}</td><td class="num"><bdi dir="ltr">@money($out)</bdi></td></tr>
<tr class="font-semibold"><td colspan="3">{{ __('ضريبة المشتريات القابلة للخصم') }}</td><td class="num"><bdi dir="ltr">@money($in)</bdi></td></tr>
@php($other = round(($l->output ?? 0) - ($l->input ?? 0) - $out + $in, 2))
@if (abs($other) >= 0.005)<tr><td colspan="3">{{ __('قيود يدوية على حسابي الضريبة وفروق تقريب') }}</td><td class="num"><bdi dir="ltr">@money($other)</bdi></td></tr>@endif
</tbody><tfoot><tr class="font-bold bg-canvas"><td colspan="3">{{ $out - $in + $other >= 0 ? __('صافي الضريبة المستحقة عليك') : __('صافي الضريبة المستحقة لك') }}</td><td class="num"><bdi dir="ltr">@money(abs($out - $in + $other))</bdi></td></tr></tfoot></table></section>
@empty
<p class="card p-4 text-muted">{{ __('لا توجد حركة ضريبية في هذه المدة.') }}</p>
@endforelse
@endsection
