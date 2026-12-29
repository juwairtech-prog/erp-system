@extends('layouts.app')
@section('title', __('سند القبض ').$doc->number)
@section('actions')<button type="button" class="btn-quiet print:hidden" onclick="window.print()">{{ __('طباعة') }}</button>@endsection
@section('content')
<dl class="mb-5 grid grid-cols-2 md:grid-cols-4 gap-x-6 gap-y-3">
    <div><dt class="text-sm text-muted">{{ __('العميل') }}</dt><dd class="font-semibold">@can('customers.view')<a class="link" href="{{ route('customers.show', $doc->customer) }}">{{ __($doc->customer->name) }}</a>@else{{ __($doc->customer->name) }}@endcan</dd></div>
    <div><dt class="text-sm text-muted">{{ __('المبلغ') }}</dt><dd class="font-semibold"><span class="num">@money($doc->amount) {{ $doc->currency_code }}</span></dd></div>
    <div><dt class="text-sm text-muted">{{ __('التاريخ') }}</dt><dd class="font-semibold"><bdi dir="ltr" class="num">{{ $doc->date->format('Y-m-d') }}</bdi></dd></div>
    <div><dt class="text-sm text-muted">{{ __('الحالة') }}</dt><dd class="font-semibold">{{ $doc->status === 'posted' ? __('مرحّل') : __('ملغى') }}</dd></div>
    <div><dt class="text-sm text-muted">{{ __('القبض في') }}</dt><dd class="font-semibold">{{ __($doc->account->name) }}</dd></div>
    <div><dt class="text-sm text-muted">{{ __('الفرع') }}</dt><dd class="font-semibold">{{ $doc->branch->name }}</dd></div>
    @if ($doc->reference)<div><dt class="text-sm text-muted">{{ __('رقم الشيك أو الحوالة') }}</dt><dd class="font-semibold"><bdi>{{ $doc->reference }}</bdi></dd></div>@endif
    <div><dt class="text-sm text-muted">{{ __('المستخدم') }}</dt><dd class="font-semibold">{{ $doc->user->name }}</dd></div>
    @if ($doc->entry && auth()->user()->can('journal.view'))<div><dt class="text-sm text-muted">{{ __('القيد') }}</dt><dd class="font-semibold"><a class="link num whitespace-nowrap" href="{{ route('journal.show', $doc->entry) }}"><bdi dir="ltr">{{ $doc->entry->number }}</bdi></a></dd></div>@endif
    @if ($doc->notes)<div class="col-span-2"><dt class="text-sm text-muted">{{ __('ملاحظات') }}</dt><dd>{{ $doc->notes }}</dd></div>@endif
</dl>
@if ($doc->allocations->isNotEmpty())<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الفاتورة') }}</th><th>{{ __('المحصّل') }}</th></tr></thead><tbody>
@foreach ($doc->allocations as $a)<tr><td>@can('sales.view')<a class="link num whitespace-nowrap" href="{{ route('sales-invoices.show', $a->invoice) }}"><bdi dir="ltr">{{ $a->invoice->number }}</bdi></a>@else<bdi dir="ltr">{{ $a->invoice->number }}</bdi>@endcan</td><td class="num">@money($a->amount)</td></tr>@endforeach
</tbody></table></div>@endif
<p class="hidden print:flex mt-16 justify-between"><span>{{ __('المستلم: ....................') }}</span><span>{{ __('المحاسب: ....................') }}</span><span>{{ __('المدير: ....................') }}</span></p>
@if ($left > 0)
<p class="my-5 font-semibold">{{ __('مبلغ غير موزع على فواتير:') }} <bdi dir="ltr" class="num">@money($left) {{ $doc->currency_code }}</bdi></p>
@if ($open->isNotEmpty())
<form method="post" action="{{ route('collections.allocate', $doc) }}" class="card overflow-x-auto print:hidden">
    @csrf<div class="p-4 flex flex-wrap items-end gap-4"><h2 class="grow">{{ __('توزيعها على الفواتير المفتوحة') }}</h2><div><label class="mb-1.5 block font-semibold" for="allocate-date">{{ __('تاريخ التوزيع') }}</label><input class="field" type="date" id="allocate-date" name="date" required value="{{ now()->format('Y-m-d') }}"></div></div>
    @php($pool = $left)
    <table class="table"><thead><tr><th>{{ __('الفاتورة') }}</th><th>{{ __('الاستحقاق') }}</th><th>{{ __('المتبقي') }}</th><th>{{ __('المسدد الآن') }}</th></tr></thead><tbody>
    @foreach ($open as $i)@php($part = round(min($pool, $i->due()), 2))@php($pool = round($pool - $part, 2))
        <tr><td class="num"><bdi dir="ltr">{{ $i->number }}</bdi></td><td><bdi dir="ltr" class="num">{{ $i->due_date->format('Y-m-d') }}</bdi></td><td class="num">@money($i->due())</td><td><input class="field num w-32!" name="allocations[{{ $i->id }}]" value="{{ old('allocations.'.$i->id, $part ?: '') }}" inputmode="decimal" dir="ltr" aria-label="{{ $i->number }}"></td></tr>
    @endforeach
    </tbody></table><div class="p-4"><button class="btn">{{ __('توزيع الدفعة') }}</button></div>
</form>
@endif
@endif
@if ($left > 0)
<form method="post" action="{{ route('collections.refund', $doc) }}" class="card p-4 mt-6 flex flex-wrap items-end gap-4 print:hidden" onsubmit="return confirm({{ Js::from(__('سيُسجَّل خروج المبلغ من الحساب المختار. هل تتابع؟')) }})">
    @csrf<h2 class="w-full">{{ __('رد المبلغ إلى العميل') }}</h2>
    <x-input name="amount" label="المبلغ" :value="$left" required inputmode="decimal" dir="ltr" />
    <x-select name="account_id" label="الدفع من" :options="$accounts->mapWithKeys(fn ($a) => [$a->id => $a->code.' - '.__($a->name)])" />
    @if ($doc->currency_code !== $doc->branch->currency_code)<x-input name="exchange_rate" label="سعر الصرف" inputmode="decimal" dir="ltr" />@endif
    <div><label class="mb-1.5 block font-semibold" for="refund-date">{{ __('التاريخ') }}</label><input class="field" type="date" id="refund-date" name="date" required value="{{ now()->format('Y-m-d') }}"></div>
    <button class="btn-quiet">{{ __('رد المبلغ') }}</button>
</form>
@endif
@if ($doc->refunds->isNotEmpty())
<section class="card overflow-x-auto mt-6"><h2 class="px-4 pt-4 pb-2">{{ __('مبالغ رُدت للعميل') }}</h2><table class="table"><tbody>
@foreach ($doc->refunds as $r)<tr><td class="num"><bdi dir="ltr">{{ $r->number }}</bdi></td><td><bdi dir="ltr" class="num">{{ $r->date->format('Y-m-d') }}</bdi></td><td>{{ __($r->account->name) }}</td><td class="num">@money($r->amount)</td></tr>@endforeach
</tbody></table></section>
@endif
@if ($doc->status === 'posted' && $doc->refunds->isEmpty() && ! $doc->customer->is_cash)
<form method="post" action="{{ route('collections.cancel', $doc) }}" class="mt-6 flex flex-wrap items-end gap-3 print:hidden" onsubmit="return confirm({{ Js::from(__('سيُنشأ قيد عكسي ويعود الدين على الفواتير. هل تتابع؟')) }})">
    @csrf<div><label class="mb-1.5 block font-semibold" for="date">{{ __('تاريخ الإلغاء') }}</label><input class="field" type="date" id="date" name="date" required value="{{ now()->format('Y-m-d') }}"></div><button class="btn-danger">{{ __('إلغاء السند') }}</button>
</form>
@endif
@endsection
