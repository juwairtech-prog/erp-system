@extends('layouts.app')
@section('title', 'ميزان المراجعة')
@section('content')
<form class="mb-5 flex flex-wrap items-end gap-4 print:hidden">
    <div><label class="mb-1.5 block font-semibold" for="from">من تاريخ</label><input class="field" type="date" id="from" name="from" value="{{ $from }}"></div>
    <div><label class="mb-1.5 block font-semibold" for="to">إلى تاريخ</label><input class="field" type="date" id="to" name="to" value="{{ $to }}"></div>
    @if ($currencies->count() > 1)<div><label class="mb-1.5 block font-semibold" for="currency">فروع العملة</label><select class="field" id="currency" name="currency">@foreach ($currencies as $c)<option value="{{ $c->code }}" @selected($c->code === $currency)>{{ $c->name }}</option>@endforeach</select></div>@endif
    <button class="btn">عرض</button><button type="button" class="btn-quiet" onclick="window.print()">طباعة</button>
</form>
<p class="mb-4">{{ $branch ? 'فرع '.$branch->name : 'كل الفروع التي تعمل بعملة '.$currencies->firstWhere('code', $currency)?->name }}، من <bdi dir="ltr" class="num">{{ $from }}</bdi> إلى <bdi dir="ltr" class="num">{{ $to }}</bdi>. المبالغ بعملة {{ $currencies->firstWhere('code', $currency)?->name }}.</p>
@php($fmt = fn ($v) => abs($v) < 0.005 ? '' : number_format($v, 2))
@php($sum = fn ($f) => $rows->sum($f))
<div class="card overflow-x-auto"><table class="table">
    <thead><tr><th rowspan="2">الرمز</th><th rowspan="2">الحساب</th><th colspan="2" class="text-center!">أول المدة</th><th colspan="2" class="text-center!">الحركة</th><th colspan="2" class="text-center!">آخر المدة</th></tr>
    <tr>@for ($i = 0; $i < 3; $i++)<th>مدين</th><th>دائن</th>@endfor</tr></thead>
    <tbody>
    @forelse ($rows as $r)
        <tr><td class="num">{{ $r->account->code }}</td><td><a class="link" href="{{ route('reports.statement', ['account_id' => $r->account->id, 'from' => $from, 'to' => $to, 'currency' => $currency]) }}">{{ $r->account->name }}</a></td>
        <td class="num">{{ $fmt(max($r->opening, 0)) }}</td><td class="num">{{ $fmt(max(-$r->opening, 0)) }}</td><td class="num">{{ $fmt($r->debit) }}</td><td class="num">{{ $fmt($r->credit) }}</td><td class="num">{{ $fmt(max($r->closing, 0)) }}</td><td class="num">{{ $fmt(max(-$r->closing, 0)) }}</td></tr>
    @empty
        <tr><td colspan="8" class="text-muted">لا توجد قيود مرحّلة حتى هذا التاريخ.</td></tr>
    @endforelse
    </tbody>
    @if ($rows->isNotEmpty())
    <tfoot><tr class="font-bold bg-canvas"><td colspan="2">الإجمالي</td>
        <td class="num">{{ number_format($sum(fn ($r) => max($r->opening, 0)), 2) }}</td><td class="num">{{ number_format($sum(fn ($r) => max(-$r->opening, 0)), 2) }}</td>
        <td class="num">{{ number_format($sum('debit'), 2) }}</td><td class="num">{{ number_format($sum('credit'), 2) }}</td>
        <td class="num">{{ number_format($sum(fn ($r) => max($r->closing, 0)), 2) }}</td><td class="num">{{ number_format($sum(fn ($r) => max(-$r->closing, 0)), 2) }}</td></tr></tfoot>
    @endif
</table></div>
@endsection
