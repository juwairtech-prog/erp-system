@extends('layouts.app')
@section('title', __('رواتب ').$doc->month->format('Y-m').' - '.$doc->branch->name)
@section('actions')<div class="flex flex-wrap gap-3 print:hidden"><button type="button" class="btn-quiet" onclick="window.print()">{{ __('طباعة') }}</button>
@if ($doc->status === 'draft')<form method="post" action="{{ route('payrolls.refresh', $doc) }}">@csrf<button class="btn-quiet">{{ __('إعادة الحساب') }}</button></form><form method="post" action="{{ route('payrolls.destroy', $doc) }}" onsubmit="return confirm({{ Js::from(__('حذف مسودة المسير؟')) }})">@csrf @method('delete')<button class="btn-danger">{{ __('حذف') }}</button></form>@endif</div>@endsection
@section('content')
@php($draft = $doc->status === 'draft')
<p class="mb-5">{{ __('الحالة:') }} <strong>{{ __(App\Modules\HR\Models\Payroll::STATUSES[$doc->status]) }}</strong>@if (auth()->user()->can('journal.view')) @if ($doc->entry){{ __('، القيد') }} <a class="link num" href="{{ route('journal.show', $doc->entry) }}"><bdi dir="ltr">{{ $doc->entry->number }}</bdi></a>@endif @if ($doc->payment){{ __('، قيد الصرف') }} <a class="link num" href="{{ route('journal.show', $doc->payment) }}"><bdi dir="ltr">{{ $doc->payment->number }}</bdi></a>@endif @endif</p>
<form method="post" action="{{ route('payrolls.update', $doc) }}">
@csrf @method('put')
<div class="card overflow-x-auto"><table class="table compact"><thead><tr><th>{{ __('الموظف') }}</th><th>{{ __('الأيام') }}</th><th>{{ __('الراتب والبدلات') }}</th><th>{{ __('إضافي') }}</th><th>{{ __('مكافأة') }}</th><th>{{ __('غياب') }}</th><th>{{ __('تأخير') }}</th><th>{{ __('خصم آخر') }}</th><th>{{ __('تأمينات') }}</th><th>{{ __('سلفة') }}</th><th>{{ __('الصافي') }}</th><th class="print:hidden"></th></tr></thead><tbody>
@foreach ($doc->lines as $l)
<tr><td class="font-semibold whitespace-nowrap">{{ $l->employee?->name }}</td><td class="num">{{ (float) $l->days }}</td><td class="num">@money($l->basic + $l->housing + $l->transport + $l->other)</td><td class="num">@money($l->overtime)@if ((float) $l->overtime_hours)<span class="block text-sm text-muted">{{ (float) $l->overtime_hours }} {{ __('ساعة') }}</span>@endif</td>
<td class="num">@if ($draft)<input class="field num w-20!" name="rows[{{ $l->id }}][bonus]" value="{{ old("rows.$l->id.bonus", (float) $l->bonus ?: '') }}" inputmode="decimal" dir="ltr" aria-label="{{ __('مكافأة ').$l->employee?->name }}">@else @money($l->bonus) @endif</td>
<td class="num">@money($l->absence)@if ((float) $l->absent_days)<span class="block text-sm text-muted">{{ (float) $l->absent_days }} {{ __('يوم') }}</span>@endif</td><td class="num">@money($l->lateness)@if ($l->late_minutes)<span class="block text-sm text-muted">{{ $l->late_minutes }} {{ __('دقيقة') }}</span>@endif</td>
<td class="num">@if ($draft)<input class="field num w-20!" name="rows[{{ $l->id }}][deduction]" value="{{ old("rows.$l->id.deduction", (float) $l->deduction ?: '') }}" inputmode="decimal" dir="ltr" aria-label="{{ __('خصم ').$l->employee?->name }}">@else @money($l->deduction) @endif</td><td class="num">@money($l->insurance)</td>
<td class="num">@if ($draft)<input class="field num w-20!" name="rows[{{ $l->id }}][advance]" value="{{ old("rows.$l->id.advance", (float) $l->advance ?: '') }}" inputmode="decimal" dir="ltr" aria-label="{{ __('سلفة ').$l->employee?->name }}">@else @money($l->advance) @endif</td>
<td class="num font-bold {{ $l->net < 0 ? 'text-red-700' : '' }}"><bdi dir="ltr">@money($l->net)</bdi></td><td class="print:hidden"><a class="link" href="{{ route('payrolls.slip', $l) }}">{{ __('القسيمة') }}</a></td></tr>
@endforeach
</tbody><tfoot><tr class="font-bold bg-canvas"><td>{{ __('الإجمالي') }}</td><td></td><td class="num">@money($doc->lines->sum(fn ($l) => $l->basic + $l->housing + $l->transport + $l->other))</td>@foreach (['overtime', 'bonus', 'absence', 'lateness', 'deduction', 'insurance', 'advance'] as $f)<td class="num">@money($doc->lines->sum($f))</td>@endforeach<td class="num whitespace-nowrap">@money($doc->net) {{ $doc->branch->currency_code }}</td><td class="print:hidden"></td></tr></tfoot></table></div>
@if ($draft)<button class="btn-quiet mt-5">{{ __('حفظ المكافآت والخصومات') }}</button>@endif
</form>
@if ($doc->lines->sum('insurance_employer') > 0)<p class="mt-4 text-muted">{{ __('تأمينات تتحملها الشركة:') }} <strong class="num">@money($doc->lines->sum('insurance_employer'))</strong></p>@endif
@can('hr.payroll_post')
<div class="mt-8 space-y-5 print:hidden">
@if ($draft)<form method="post" action="{{ route('payrolls.post', $doc) }}" class="card p-4 flex flex-wrap items-end gap-4" onsubmit="return confirm({{ Js::from(__('سيُسجَّل قيد الرواتب وتُخصم أقساط السلف. احفظ تعديلاتك أولًا. هل تتابع؟')) }})">@csrf<x-input name="date" label="تاريخ القيد" type="date" :value="$date" required /><button class="btn">{{ __('ترحيل المسير') }}</button></form>
@elseif ($doc->status === 'posted')<form method="post" action="{{ route('payrolls.pay', $doc) }}" class="card p-4 flex flex-wrap items-end gap-4">@csrf<x-select name="account_id" label="الدفع من" :options="$accounts->mapWithKeys(fn ($a) => [$a->id => $a->code.' - '.__($a->name)])" /><x-input name="date" label="تاريخ الصرف" type="date" :value="now()->format('Y-m-d')" required /><button class="btn">{{ __('صرف الرواتب') }}</button></form>@endif
@unless ($draft)<form method="post" action="{{ route('payrolls.undo', $doc) }}" class="flex flex-wrap items-end gap-3" onsubmit="return confirm({{ Js::from(__('سيُنشأ قيد عكسي. هل تتابع؟')) }})">@csrf<div><label class="mb-1.5 block font-semibold" for="undo-date">{{ __('تاريخ الإلغاء') }}</label><input class="field" type="date" id="undo-date" name="date" required value="{{ now()->format('Y-m-d') }}"></div><button class="btn-danger">{{ $doc->status === 'paid' ? __('إلغاء الصرف') : __('إلغاء الترحيل') }}</button></form>@endunless
</div>
@endcan
<script>document.querySelectorAll('td [inputmode]').forEach(i => i.addEventListener('input', () => i.value = i.value.replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/٫/g, '.').replace(/[,٬\s]/g, '')));</script>
@endsection
