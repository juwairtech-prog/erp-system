@extends('layouts.app')
@section('title', __('السلفة ').$doc->number)
@section('actions')<button type="button" class="btn-quiet print:hidden" onclick="window.print()">{{ __('طباعة') }}</button>@endsection
@section('content')
<dl class="mb-6 grid grid-cols-2 md:grid-cols-4 gap-x-6 gap-y-4">
    <div><dt class="text-sm text-muted">{{ __('الموظف') }}</dt><dd class="font-semibold">{{ $doc->employee?->name }}</dd></div>
    <div><dt class="text-sm text-muted">{{ __('الفرع') }}</dt><dd class="font-semibold">{{ $doc->branch->name }}</dd></div>
    <div><dt class="text-sm text-muted">{{ __('التاريخ') }}</dt><dd class="font-semibold"><bdi dir="ltr" class="num">{{ $doc->date->format('Y-m-d') }}</bdi></dd></div>
    <div><dt class="text-sm text-muted">{{ __('الدفع من') }}</dt><dd class="font-semibold">{{ __($doc->account->name) }}</dd></div>
    <div><dt class="text-sm text-muted">{{ __('المبلغ') }}</dt><dd class="font-semibold"><span class="num">@money($doc->amount) {{ $doc->branch->currency_code }}</span></dd></div>
    <div><dt class="text-sm text-muted">{{ __('القسط الشهري') }}</dt><dd class="font-semibold"><span class="num">@money($doc->monthly)</span></dd></div>
    <div><dt class="text-sm text-muted">{{ __('المتبقي') }}</dt><dd class="font-semibold"><span class="num">@money($doc->left())</span></dd></div>
    <div><dt class="text-sm text-muted">{{ __('الحالة') }}</dt><dd class="font-semibold">{{ $doc->status === 'cancelled' ? __('ملغاة') : ($doc->left() > 0 ? __('قائمة') : __('مسددة')) }}</dd></div>
    @if ($doc->entry && auth()->user()->can('journal.view'))<div><dt class="text-sm text-muted">{{ __('القيد') }}</dt><dd class="font-semibold"><a class="link num" href="{{ route('journal.show', $doc->entry) }}"><bdi dir="ltr">{{ $doc->entry->number }}</bdi></a></dd></div>@endif
</dl>
@if ($doc->repayments->isNotEmpty())<section class="card overflow-x-auto mb-6"><h2 class="px-4 pt-4 pb-2">{{ __('السداد') }}</h2><table class="table"><tbody>@foreach ($doc->repayments as $r)<tr><td><bdi dir="ltr" class="num">{{ $r->date->format('Y-m-d') }}</bdi></td><td>{{ $r->payroll_line_id ? __('من الراتب') : __('نقدًا') }}</td><td class="num font-semibold">@money($r->amount)</td></tr>@endforeach</tbody></table></section>@endif
<p class="hidden print:flex mt-16 justify-between"><span>{{ __('المستلم: ....................') }}</span><span>{{ __('المحاسب: ....................') }}</span><span>{{ __('المدير: ....................') }}</span></p>
@if ($doc->left() > 0)
<form method="post" action="{{ route('advances.repay', $doc) }}" class="card p-4 flex flex-wrap items-end gap-4 print:hidden">@csrf<h2 class="w-full">{{ __('سداد نقدي خارج الراتب') }}</h2>
    <x-input name="amount" label="المبلغ" :value="$doc->left()" required inputmode="decimal" dir="ltr" /><x-select name="account_id" label="القبض في" :options="$accounts->mapWithKeys(fn ($a) => [$a->id => $a->code.' - '.__($a->name)])" /><x-input name="date" label="التاريخ" type="date" :value="now()->format('Y-m-d')" required /><button class="btn-quiet">{{ __('تسجيل السداد') }}</button></form>
@endif
@if ($doc->status === 'posted' && (float) $doc->repaid === 0.0)
<form method="post" action="{{ route('advances.cancel', $doc) }}" class="mt-6 flex flex-wrap items-end gap-3 print:hidden" onsubmit="return confirm({{ Js::from(__('سيُنشأ قيد عكسي وتُلغى السلفة. هل تتابع؟')) }})">@csrf<div><label class="mb-1.5 block font-semibold" for="cancel-date">{{ __('تاريخ الإلغاء') }}</label><input class="field" type="date" id="cancel-date" name="date" required value="{{ now()->format('Y-m-d') }}"></div><button class="btn-danger">{{ __('إلغاء السلفة') }}</button></form>
@endif
@endsection
