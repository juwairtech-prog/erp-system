@extends('layouts.app')
@section('title', __('قائمة الدخل'))
@section('content')
@include('reports.filters')
<p class="mb-4">{{ $branch ? $branch->name : ($into ? __('كل الفروع مجمعة') : __('كل الفروع التي تعمل بعملة ').$view) }}{{ __('، من') }} <bdi dir="ltr" class="num">{{ $from }}</bdi> {{ __('إلى') }} <bdi dir="ltr" class="num">{{ $to }}</bdi>{{ __('. المبالغ بعملة') }} {{ __($currency->name) }}.@if ($into) {{ __('الفروع ذات العملات الأخرى محولة بمتوسط سعر الصرف خلال المدة.') }}@endif</p>
@php($cols = $branches->count() + 1 + ($branches->count() > 1 ? 1 : 0))
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('البند') }}</th>@foreach ($branches as $b)<th>{{ $b->name }}</th>@endforeach @if ($branches->count() > 1)<th>{{ __('الإجمالي') }}</th>@endif</tr></thead><tbody>
@foreach ($r['revenue'] as $x)@include('reports.row', ['label' => __($x->account->name), 'values' => $x->amounts])@endforeach
@include('reports.row', ['label' => __('صافي الإيرادات'), 'values' => $r['totals']['revenue'], 'strong' => true])
@foreach ($r['cost'] as $x)@include('reports.row', ['label' => __($x->account->name), 'values' => $x->amounts])@endforeach
@include('reports.row', ['label' => __('مجمل الربح'), 'values' => $r['gross'], 'strong' => true])
@foreach ($r['expense'] as $x)@include('reports.row', ['label' => __($x->account->name), 'values' => $x->amounts])@endforeach
@include('reports.row', ['label' => __('إجمالي المصروفات التشغيلية'), 'values' => $r['totals']['expense'], 'strong' => true])
@include('reports.row', ['label' => __('صافي الربح'), 'values' => $r['net'], 'strong' => true])
<tr class="text-muted"><td>{{ __('صافي الربح من الإيرادات') }}</td>@foreach ([...$branches->modelKeys(), ...($branches->count() > 1 ? ['total'] : [])] as $k)<td class="num"><bdi dir="ltr">{{ abs($r['totals']['revenue'][$k]) < 0.005 ? '' : number_format($r['net'][$k] / $r['totals']['revenue'][$k] * 100, 1).'%' }}</bdi></td>@endforeach</tr>
</tbody></table></div>
@endsection
