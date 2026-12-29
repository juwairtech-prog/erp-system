@extends('layouts.app')
@section('title', __('قسيمة راتب ').$payroll->month->format('Y-m'))
@section('actions')<button type="button" class="btn-quiet print:hidden" onclick="window.print()">{{ __('طباعة') }}</button>@endsection
@section('content')
<dl class="mb-6 grid grid-cols-2 md:grid-cols-4 gap-x-6 gap-y-4">
    <div><dt class="text-sm text-muted">{{ __('الموظف') }}</dt><dd class="font-semibold">{{ $line->employee?->name }}</dd></div>
    <div><dt class="text-sm text-muted">{{ __('الرقم الوظيفي') }}</dt><dd class="font-semibold">{{ $line->employee?->number }}</dd></div>
    <div><dt class="text-sm text-muted">{{ __('الفرع') }}</dt><dd class="font-semibold">{{ $payroll->branch->name }}</dd></div>
    <div><dt class="text-sm text-muted">{{ __('أيام العمل') }}</dt><dd class="font-semibold"><span class="num">{{ (float) $line->days }}</span></dd></div>
</dl>
<div class="grid sm:grid-cols-2 gap-6 max-w-3xl items-start">
<section class="card"><h2 class="px-4 pt-4 pb-2">{{ __('المستحقات') }}</h2><table class="table"><tbody>
@foreach (['basic' => __('الأساسي'), 'housing' => __('بدل السكن'), 'transport' => __('بدل النقل'), 'other' => __('بدلات أخرى'), 'overtime' => __('عمل إضافي'), 'bonus' => __('مكافأة')] as $k => $label)@if ((float) $line->$k)<tr><td>{{ $label }}</td><td class="num">@money($line->$k)</td></tr>@endif @endforeach
</tbody><tfoot><tr class="font-bold bg-canvas"><td>{{ __('الإجمالي') }}</td><td class="num">@money($line->gross())</td></tr></tfoot></table></section>
<section class="card"><h2 class="px-4 pt-4 pb-2">{{ __('الخصومات') }}</h2><table class="table"><tbody>
@foreach (['absence' => __('غياب'), 'lateness' => __('تأخير'), 'insurance' => __('تأمينات'), 'advance' => __('سلفة'), 'deduction' => __('خصم آخر')] as $k => $label)@if ((float) $line->$k)<tr><td>{{ $label }}</td><td class="num">@money($line->$k)</td></tr>@endif @endforeach
</tbody><tfoot><tr class="font-bold bg-canvas"><td>{{ __('الإجمالي') }}</td><td class="num">@money($line->deductions())</td></tr></tfoot></table></section>
</div>
<p class="mt-6 text-lg">{{ __('الصافي:') }} <strong class="num">@money($line->net) {{ $payroll->branch->currency_code }}</strong></p>
<p class="hidden print:flex mt-16 justify-between"><span>{{ __('المستلم: ....................') }}</span><span>{{ __('المحاسب: ....................') }}</span></p>
@endsection
