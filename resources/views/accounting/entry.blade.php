@extends('layouts.app')
@section('title', $entry->number ? __('القيد ').$entry->number : __('مسودة قيد ').$entry->id)
@section('actions')
<div class="flex flex-wrap gap-3 print:hidden">
    <button type="button" class="btn-quiet" onclick="window.print()">{{ __('طباعة') }}</button>
    @if (! $entry->isPosted())
        @can('journal.create')
            <a class="btn-quiet" href="{{ route('journal.edit', $entry) }}">{{ __('تعديل') }}</a>
            <form method="post" action="{{ route('journal.destroy', $entry) }}" onsubmit="return confirm({{ Js::from(__('حذف هذه المسودة؟')) }})">@csrf @method('delete')<button class="btn-danger">{{ __('حذف') }}</button></form>
        @endcan
        @can('journal.post')<form method="post" action="{{ route('journal.post', $entry) }}" onsubmit="return confirm({{ Js::from(__('بعد الترحيل لا يمكن تعديل القيد. هل تتابع؟')) }})">@csrf<button class="btn">{{ __('ترحيل') }}</button></form>@endcan
    @endif
</div>
@endsection
@section('content')
<dl class="mb-5 grid sm:grid-cols-3 gap-x-6 gap-y-3">
    <div><dt class="text-sm text-muted">{{ __('التاريخ') }}</dt><dd class="font-semibold num"><bdi dir="ltr">{{ $entry->date->format('Y-m-d') }}</bdi></dd></div>
    <div><dt class="text-sm text-muted">{{ __('الفرع') }}</dt><dd class="font-semibold">{{ $entry->branch->name }} ({{ __($entry->branch->currency->name) }})</dd></div>
    <div><dt class="text-sm text-muted">{{ __('الحالة') }}</dt><dd class="font-semibold">{{ $entry->isPosted() ? __('مرحّل، رحّله ').$entry->poster->name : __('مسودة، كتبها ').$entry->creator->name }}</dd></div>
    <div class="sm:col-span-3"><dt class="text-sm text-muted">{{ __('البيان') }}</dt><dd class="font-semibold">{{ $entry->description }}</dd></div>
</dl>
@if ($entry->reversalOf)<p class="mb-4">{{ __('هذا القيد يعكس') }} <a class="link" href="{{ route('journal.show', $entry->reversalOf) }}"><bdi dir="ltr">{{ $entry->reversalOf->number }}</bdi></a>.</p>@endif
@if ($entry->reversedBy)<p class="mb-4">{{ __('عُكس هذا القيد بالقيد') }} <a class="link" href="{{ route('journal.show', $entry->reversedBy) }}"><bdi dir="ltr">{{ $entry->reversedBy->number }}</bdi></a>.</p>@endif
@php($foreign = $entry->lines->contains(fn ($l) => $l->currency_code !== $entry->branch->currency_code))
<div class="card overflow-x-auto"><table class="table">
    <thead><tr><th>{{ __('الحساب') }}</th><th>{{ __('البيان') }}</th>@if ($foreign)<th>{{ __('المبلغ الأصلي') }}</th><th>{{ __('السعر') }}</th>@endif<th>{{ __('مدين') }}</th><th>{{ __('دائن') }}</th></tr></thead>
    <tbody>
    @foreach ($entry->lines as $l)
        <tr><td><span class="num">{{ $l->account->code }}</span> {{ __($l->account->name) }}@if ($l->party): {{ $l->party->name }}@endif</td><td>{{ $l->description }}</td>
        @if ($foreign)<td class="num whitespace-nowrap">{{ number_format((float) $l->foreign_debit + (float) $l->foreign_credit, 2) }} {{ $l->currency_code }}</td><td class="num">{{ (float) $l->exchange_rate }}</td>@endif
        <td class="num">{{ (float) $l->debit ? number_format((float) $l->debit, 2) : '' }}</td><td class="num">{{ (float) $l->credit ? number_format((float) $l->credit, 2) : '' }}</td></tr>
    @endforeach
    </tbody>
    <tfoot><tr class="font-bold bg-canvas"><td colspan="{{ $foreign ? 4 : 2 }}">{{ __('الإجمالي') }}</td><td class="num">{{ number_format((float) $entry->lines->sum('debit'), 2) }}</td><td class="num">{{ number_format((float) $entry->lines->sum('credit'), 2) }}</td></tr></tfoot>
</table></div>
@if ($entry->isPosted() && ! $entry->source_type && ! $entry->reversal_of_id && ! $entry->reversedBy)
    @can('journal.post')
    <form method="post" action="{{ route('journal.reverse', $entry) }}" class="mt-6 flex flex-wrap items-end gap-3 print:hidden" onsubmit="return confirm({{ Js::from(__('سيُنشأ قيد عكسي مرحّل. هل تتابع؟')) }})">
        @csrf<div><label class="mb-1.5 block font-semibold" for="date">{{ __('تاريخ العكس') }}</label><input class="field" type="date" id="date" name="date" required value="{{ max(now()->format('Y-m-d'), $entry->date->format('Y-m-d')) }}"></div>
        <button class="btn-danger">{{ __('عكس القيد') }}</button>
    </form>
    @endcan
@endif
@endsection
