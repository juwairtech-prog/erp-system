@extends('layouts.app')
@section('title', __('سلف الموظفين'))
@section('content')
<details class="card mb-6" @if ($errors->any() || request('employee_id')) open @endif><summary class="p-4 font-semibold cursor-pointer text-accent">{{ __('صرف سلفة') }}</summary>
<form method="post" action="{{ route('advances.store') }}" class="px-6 pb-6 grid sm:grid-cols-2 lg:grid-cols-3 gap-5">@csrf
    <x-select name="employee_id" label="الموظف" :options="['' => __('اختر الموظف')] + $employees->mapWithKeys(fn ($e) => [$e->id => $e->number.' - '.$e->name])->all()" :value="request('employee_id')" />
    <x-input name="date" label="التاريخ" type="date" :value="now()->format('Y-m-d')" required /><x-input name="amount" label="المبلغ" :value="request('amount')" required inputmode="decimal" dir="ltr" />
    <x-input name="monthly" label="القسط الشهري" :value="request('monthly')" required inputmode="decimal" dir="ltr" hint="يُخصم من راتبه كل شهر حتى تنتهي." />
    <x-select name="account_id" label="الدفع من" :options="$accounts->mapWithKeys(fn ($a) => [$a->id => $a->code.' - '.__($a->name)])" /><x-input name="notes" label="ملاحظات" />
    <div><button class="btn">{{ __('صرف السلفة') }}</button></div>
</form></details>
<form class="mb-5 flex items-end gap-4"><x-check name="open" label="غير المسددة فقط" :checked="request()->boolean('open')" /><button class="btn-quiet">{{ __('عرض') }}</button></form>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('الموظف') }}</th><th>{{ __('الفرع') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('المسدد') }}</th><th>{{ __('المتبقي') }}</th></tr></thead><tbody>
@forelse ($docs as $d)
<tr><td><a class="link num" href="{{ route('advances.show', $d) }}"><bdi dir="ltr">{{ $d->number }}</bdi></a></td><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ $d->date->format('Y-m-d') }}</bdi></td><td>{{ $d->employee?->name }}</td><td>{{ $d->branch->name }}</td><td class="num whitespace-nowrap">@money($d->amount) {{ $d->branch->currency_code }}</td><td class="num">@money($d->repaid)</td><td class="num font-semibold">@if ($d->status === 'cancelled')<span class="text-red-700">{{ __('ملغاة') }}</span>@else @money($d->left()) @endif</td></tr>
@empty
<tr><td colspan="7" class="text-muted">{{ __('لا توجد سلف.') }}</td></tr>
@endforelse
</tbody></table></div>
{{ $docs->links() }}
@endsection
