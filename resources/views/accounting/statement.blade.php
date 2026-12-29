@extends('layouts.app')
@section('title', $account ? 'كشف حساب '.$account->name : 'كشف حساب')
@section('content')
<form class="mb-5 flex flex-wrap items-end gap-4 print:hidden">
    <div class="min-w-64"><label class="mb-1.5 block font-semibold" for="account_id">الحساب</label><select class="field" id="account_id" name="account_id" required><option value="">اختر الحساب</option>@foreach ($accounts as $a)<option value="{{ $a->id }}" @selected($account?->id === $a->id)>{{ $a->code }} - {{ $a->name }}</option>@endforeach</select></div>
    <div><label class="mb-1.5 block font-semibold" for="from">من تاريخ</label><input class="field" type="date" id="from" name="from" value="{{ $from }}"></div>
    <div><label class="mb-1.5 block font-semibold" for="to">إلى تاريخ</label><input class="field" type="date" id="to" name="to" value="{{ $to }}"></div>
    @if ($currencies->count() > 1)<div><label class="mb-1.5 block font-semibold" for="currency">فروع العملة</label><select class="field" id="currency" name="currency">@foreach ($currencies as $c)<option value="{{ $c->code }}" @selected($c->code === $currency)>{{ $c->name }}</option>@endforeach</select></div>@endif
    <button class="btn">عرض</button><button type="button" class="btn-quiet" onclick="window.print()">طباعة</button>
</form>
<p class="mb-4">{{ $branch ? 'فرع '.$branch->name : 'كل الفروع التي تعمل بعملة '.$currencies->firstWhere('code', $currency)?->name }}، من <bdi dir="ltr" class="num">{{ $from }}</bdi> إلى <bdi dir="ltr" class="num">{{ $to }}</bdi>. المبالغ بعملة {{ $currencies->firstWhere('code', $currency)?->name }}.</p>
@if ($result)
@php($bal = fn ($v) => number_format(abs($v), 2).(abs($v) < 0.005 ? '' : ($v > 0 ? ' مدين' : ' دائن')))
<div class="card overflow-x-auto"><table class="table">
    <thead><tr><th>التاريخ</th><th>القيد</th><th>البيان</th>@unless ($branch)<th>الفرع</th>@endunless<th>مدين</th><th>دائن</th><th>الرصيد</th></tr></thead>
    <tbody>
        <tr class="bg-canvas"><td colspan="{{ $branch ? 5 : 6 }}">الرصيد الافتتاحي</td><td class="num whitespace-nowrap">{{ $bal($result['opening']) }}</td></tr>
    @foreach ($result['rows'] as $r)
        <tr><td class="num whitespace-nowrap"><bdi dir="ltr">{{ $r->date }}</bdi></td><td class="whitespace-nowrap">@can('journal.view')<a class="link" href="{{ route('journal.show', $r->entry_id) }}"><bdi dir="ltr">{{ $r->number }}</bdi></a>@else<bdi dir="ltr">{{ $r->number }}</bdi>@endcan</td><td>{{ $r->description ?: $r->entry_description }}</td>@unless ($branch)<td>{{ $r->branch }}</td>@endunless
        <td class="num">{{ (float) $r->debit ? number_format($r->debit, 2) : '' }}</td><td class="num">{{ (float) $r->credit ? number_format($r->credit, 2) : '' }}</td><td class="num whitespace-nowrap">{{ $bal($r->balance) }}</td></tr>
    @endforeach
    </tbody>
    <tfoot><tr class="font-bold bg-canvas"><td colspan="{{ $branch ? 3 : 4 }}">الإجمالي والرصيد الختامي</td><td class="num">{{ number_format($result['rows']->sum('debit'), 2) }}</td><td class="num">{{ number_format($result['rows']->sum('credit'), 2) }}</td><td class="num whitespace-nowrap">{{ $bal($result['closing']) }}</td></tr></tfoot>
</table></div>
@endif
@endsection
