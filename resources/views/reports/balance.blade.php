@extends('layouts.app')
@section('title', __('المركز المالي'))
@section('content')
@include('reports.filters', ['period' => false])
<p class="mb-4">{{ $branch ? $branch->name : ($into ? __('كل الفروع مجمعة') : __('كل الفروع التي تعمل بعملة ').$view) }}{{ __('، في') }} <bdi dir="ltr" class="num">{{ $to }}</bdi>{{ __('. المبالغ بعملة') }} {{ __($currency->name) }}.@if ($into) {{ __('الفروع ذات العملات الأخرى محولة بسعر الصرف في هذا التاريخ.') }}@endif</p>
@php($e = $r['elimination'])
@php($cell = fn ($v = 0) => $e ? ['elimination' => $v] : [])
@php($zero = fn ($v) => $branches->mapWithKeys(fn ($b) => [$b->id => 0.0])->all() + ['total' => 0.0])
@if (abs($r['gap']) >= 0.005)<p class="mb-5 rounded-md border border-red-300 bg-red-50 px-4 py-3 text-red-800">{{ __('القائمة غير متوازنة بفرق') }} <bdi dir="ltr" class="num">@money($r['gap'])</bdi>{{ __('. أبلغ مدير النظام.') }}</p>@endif
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('البند') }}</th>@foreach ($branches as $b)<th>{{ $b->name }}</th>@endforeach @if ($e)<th>{{ __('الاستبعادات') }}</th>@endif @if ($branches->count() > 1)<th>{{ __('الإجمالي') }}</th>@endif</tr></thead><tbody>
@foreach ($r['asset'] as $x)@include('reports.row', ['label' => __($x->account->name), 'values' => $x->amounts] + $cell($e && $x->account->id === $e['account_id'] ? -$e['interbranch'] : 0))@endforeach
@if ($e && abs($e['transit']) >= 0.005)@include('reports.row', ['label' => __('بضاعة بالطريق بين الفروع'), 'values' => $zero(0)] + $cell($e['transit']))@endif
@if ($e && abs($e['difference']) >= 0.005)@include('reports.row', ['label' => __('فرق جاري الفروع (ترجمة أو قيود غير مطابقة)'), 'values' => $zero(0)] + $cell($e['difference']))@endif
@include('reports.row', ['label' => __('إجمالي الأصول'), 'values' => $r['totals']['asset'], 'strong' => true] + $cell())
@foreach ($r['liability'] as $x)@include('reports.row', ['label' => __($x->account->name), 'values' => $x->amounts] + $cell())@endforeach
@include('reports.row', ['label' => __('إجمالي الالتزامات'), 'values' => $r['totals']['liability'], 'strong' => true] + $cell())
@foreach ($r['equity'] as $x)@include('reports.row', ['label' => __($x->account->name), 'values' => $x->amounts] + $cell())@endforeach
@include('reports.row', ['label' => __('أرباح السنوات السابقة'), 'values' => $r['prior']] + $cell())
@include('reports.row', ['label' => __('ربح السنة الحالية'), 'values' => $r['profit']] + $cell())
@if (array_filter($r['translation']))@include('reports.row', ['label' => __('فرق ترجمة العملات'), 'values' => $r['translation']] + $cell())@endif
@include('reports.row', ['label' => __('إجمالي الالتزامات وحقوق الملكية'), 'values' => $r['claims'], 'strong' => true] + $cell())
</tbody></table></div>
@endsection
