@extends('layouts.app')
@section('title', __('نسب الضريبة'))
@section('content')
<p class="mb-5 max-w-3xl">{{ __('غيّر النسبة متى تغيّر النظام في بلدك: أدخل النسبة الجديدة وتاريخ بدء العمل بها. المستندات السابقة تحتفظ بنسبتها، ويمكن تعديل النسبة في أي سطر داخل الفاتورة نفسها.') }}</p>
<form method="post" action="{{ route('taxes.store') }}" class="card p-6 mb-6 max-w-3xl grid sm:grid-cols-2 gap-5">
    @csrf
    <x-input name="rate" label="النسبة الجديدة %" required inputmode="decimal" dir="ltr" hint="ضع 0 إن كان الفرع غير مسجل في الضريبة." />
    <x-input name="effective_date" label="تسري من تاريخ" type="date" required :value="now()->format('Y-m-d')" />
    <fieldset class="sm:col-span-2"><legend class="mb-1.5 font-semibold">{{ __('الفروع') }}</legend><div class="grid grid-cols-2 sm:grid-cols-3 gap-x-4">
        @foreach ($branches as $b)<x-check name="branches[]" :value="$b->id" :label="$b->name.' ('.__($b->country->name).')'" :checked="in_array($b->id, old('branches', []))" />@endforeach
    </div></fieldset>
    <button class="btn sm:justify-self-start">{{ __('حفظ النسبة') }}</button>
</form>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الفرع') }}</th><th>{{ __('النسبة') }}</th><th>{{ __('تسري من') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead><tbody>
@foreach ($rates as $group)
    @php($now = $group->first(fn ($r) => $r->effective_date->format('Y-m-d') <= now()->format('Y-m-d')))
    @foreach ($group as $r)
    <tr><td class="font-semibold">{{ $r->branch->name }}</td><td><bdi class="num">{{ (float) $r->rate }}%</bdi></td><td>@if ($r->effective_date->year > 2000)<bdi dir="ltr" class="num">{{ $r->effective_date->format('Y-m-d') }}</bdi>@else {{ __('من البداية') }} @endif</td>
    <td>@if ($r->is($now))<span class="font-semibold text-teal-800">{{ __('سارية الآن') }}</span>@elseif ($r->effective_date->isFuture())<span class="font-semibold text-amber-800">{{ __('قادمة') }}</span>@else<span class="text-muted">{{ __('سابقة') }}</span>@endif</td>
    <td>@if ($r->effective_date->isFuture())<form method="post" action="{{ route('taxes.destroy', $r) }}">@csrf @method('delete')<button class="text-red-700 cursor-pointer">{{ __('حذف') }}</button></form>@endif</td></tr>
    @endforeach
@endforeach
</tbody></table></div>
@endsection
