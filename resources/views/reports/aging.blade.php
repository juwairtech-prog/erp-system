@extends('layouts.app')
@section('title', $party === 'customers' ? __('أعمار ديون العملاء') : __('أعمار مستحقات الموردين'))
@section('actions')<div class="flex gap-3 print:hidden"><a class="btn-quiet" href="{{ route('reports.aging', $party === 'customers' ? 'suppliers' : 'customers') }}">{{ $party === 'customers' ? __('الموردون') : __('العملاء') }}</a><button type="button" class="btn-quiet" onclick="window.print()">{{ __('طباعة') }}</button></div>@endsection
@section('content')
<p class="mb-4">{{ $branch ? $branch->name : __('كل الفروع') }}{{ __('، اليوم') }} <bdi dir="ltr" class="num">{{ now()->format('Y-m-d') }}</bdi>{{ __('، حسب تاريخ الاستحقاق. عمود «أخرى» للأرصدة الافتتاحية والدفعات المقدمة والقيود اليدوية.') }}</p>
@forelse ($groups as $code => $rows)
<section class="card overflow-x-auto mb-6"><h2 class="px-4 pt-4 pb-2">{{ $code }}</h2><table class="table"><thead><tr><th>{{ __('الاسم') }}</th><th>{{ __('غير مستحق') }}</th><th>{{ __('1-30 يومًا') }}</th><th>{{ __('31-60 يومًا') }}</th><th>{{ __('61-90 يومًا') }}</th><th>{{ __('أكثر من 90') }}</th><th>{{ __('أخرى') }}</th><th>{{ __('الرصيد') }}</th></tr></thead><tbody>
@foreach ($rows as $r)
<tr><td>@if ($r->party_id && auth()->user()->can($party.'.view'))<a class="link" href="{{ route($party.'.show', $r->party_id) }}">{{ __($r->name) }}</a>@else{{ $r->name ? __($r->name) : __('بلا اسم') }}@endif</td>
@foreach (['b0', 'b30', 'b60', 'b90', 'b91', 'other'] as $k)<td class="num {{ $k === 'b91' && $r->$k > 0 ? 'text-red-700 font-semibold' : '' }}"><bdi dir="ltr">{{ abs($r->$k) < 0.005 ? '' : number_format($r->$k, 2) }}</bdi></td>@endforeach<td class="num font-semibold"><bdi dir="ltr">@money($r->balance)</bdi></td></tr>
@endforeach
</tbody><tfoot><tr class="font-bold bg-canvas"><td>{{ __('الإجمالي') }}</td>@foreach (['b0', 'b30', 'b60', 'b90', 'b91', 'other', 'balance'] as $k)<td class="num"><bdi dir="ltr">@money($rows->sum($k))</bdi></td>@endforeach</tr></tfoot></table></section>
@empty
<p class="card p-4 text-muted">{{ __('لا توجد أرصدة.') }}</p>
@endforelse
@endsection
