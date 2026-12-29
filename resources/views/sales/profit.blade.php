@extends('layouts.app')
@section('title', __('أرباح المبيعات'))
@section('content')
<form class="mb-5 flex flex-wrap items-end gap-4 print:hidden">
    <div><label class="mb-1.5 block font-semibold" for="from">{{ __('من تاريخ') }}</label><input class="field" type="date" id="from" name="from" value="{{ $from }}"></div>
    <div><label class="mb-1.5 block font-semibold" for="to">{{ __('إلى تاريخ') }}</label><input class="field" type="date" id="to" name="to" value="{{ $to }}"></div>
    <x-select name="by" label="حسب" :options="App\Modules\Sales\Http\Controllers\ProfitController::GROUPS" :value="$by" />
    <button class="btn">{{ __('عرض') }}</button><button type="button" class="btn-quiet" onclick="window.print()">{{ __('طباعة') }}</button>
</form>
<p class="mb-4 text-muted">{{ __('بعد المرتجعات وقبل الضريبة والمصروفات التشغيلية. التكلفة هي متوسط تكلفة الصنف وقت خروجه.') }}</p>
@php($rate = fn ($n, $c) => abs($n) < 0.005 ? '' : number_format(($n - $c) / $n * 100, 1).'%')
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __(App\Modules\Sales\Http\Controllers\ProfitController::GROUPS[$by]) }}</th>@if ($by === 'item')<th>{{ __('الكمية') }}</th>@endif<th>{{ __('المبيعات') }}</th><th>{{ __('التكلفة') }}</th><th>{{ __('الربح') }}</th><th>{{ __('هامش الربح') }}</th></tr></thead><tbody>
@forelse ($rows as $r)
    <tr><td>@if ($by === 'invoice' && auth()->user()->can('sales.view'))<a class="link" href="{{ route('sales-invoices.show', $r->id) }}"><bdi dir="ltr">{{ $r->label }}</bdi></a>@else<bdi>{{ __($r->label) }}</bdi>@endif</td>@if ($by === 'item')<td class="num">@qty($r->quantity)</td>@endif
    <td class="num whitespace-nowrap"><bdi dir="ltr">@money($r->net) {{ $r->currency_code }}</bdi></td><td class="num"><bdi dir="ltr">@money($r->cost)</bdi></td><td class="num font-semibold {{ $r->profit < 0 ? 'text-red-700' : 'text-teal-800' }}"><bdi dir="ltr">@money($r->profit)</bdi></td><td class="num"><bdi dir="ltr">{{ $rate($r->net, $r->cost) }}</bdi></td></tr>
@empty
    <tr><td colspan="6" class="text-muted">{{ __('لا توجد مبيعات في هذه المدة.') }}</td></tr>
@endforelse
</tbody><tfoot>@foreach ($totals as $t)<tr class="font-bold bg-canvas"><td colspan="{{ $by === 'item' ? 2 : 1 }}">{{ __('الإجمالي') }}</td><td class="num whitespace-nowrap"><bdi dir="ltr">@money($t->net) {{ $t->currency_code }}</bdi></td><td class="num"><bdi dir="ltr">@money($t->cost)</bdi></td><td class="num"><bdi dir="ltr">@money($t->net - $t->cost)</bdi></td><td class="num"><bdi dir="ltr">{{ $rate($t->net, $t->cost) }}</bdi></td></tr>@endforeach</tfoot></table></div>
{{ $rows->links() }}
@endsection
