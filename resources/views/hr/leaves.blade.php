@extends('layouts.app')
@section('title', __('الإجازات'))
@section('content')
@can('hr.leaves')
<details class="card mb-6" @if ($errors->any()) open @endif><summary class="p-4 font-semibold cursor-pointer text-accent">{{ __('تسجيل إجازة') }}</summary>
<form method="post" action="{{ route('leaves.store') }}" class="px-6 pb-6 grid sm:grid-cols-2 lg:grid-cols-3 gap-5">@csrf
    <x-select name="employee_id" label="الموظف" :options="['' => __('اختر الموظف')] + $employees->mapWithKeys(fn ($e) => [$e->id => $e->number.' - '.$e->name])->all()" />
    <x-select name="type" label="النوع" :options="App\Modules\HR\Models\Leave::TYPES" />
    <x-input name="from_date" label="من تاريخ" type="date" required /><x-input name="to_date" label="إلى تاريخ" type="date" required /><x-input name="notes" label="ملاحظات" />
    <div class="self-end"><button class="btn">{{ __('تسجيل') }}</button></div>
</form></details>
@endcan
<form class="mb-5 flex flex-wrap items-end gap-4"><div><label class="mb-1.5 block font-semibold" for="status">{{ __('الحالة') }}</label><select class="field" id="status" name="status"><option value="">{{ __('الكل') }}</option>@foreach (App\Modules\HR\Models\Leave::STATUSES as $k => $v)<option value="{{ $k }}" @selected(request('status') === $k)>{{ __($v) }}</option>@endforeach</select></div><button class="btn-quiet">{{ __('عرض') }}</button></form>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الموظف') }}</th><th>{{ __('النوع') }}</th><th>{{ __('من') }}</th><th>{{ __('إلى') }}</th><th>{{ __('الأيام') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('ملاحظات') }}</th><th></th></tr></thead><tbody>
@forelse ($leaves as $l)
<tr><td class="font-semibold">{{ $l->employee->name }}</td><td>{{ __(App\Modules\HR\Models\Leave::TYPES[$l->type]) }}</td><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ $l->from_date->format('Y-m-d') }}</bdi></td><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ $l->to_date->format('Y-m-d') }}</bdi></td><td class="num">{{ $l->days }}</td><td class="font-semibold {{ ['approved' => 'text-teal-800', 'pending' => 'text-amber-800'][$l->status] ?? 'text-muted' }}">{{ __(App\Modules\HR\Models\Leave::STATUSES[$l->status]) }}</td><td>{{ $l->notes }}</td>
<td>@can('hr.leaves')@if ($l->status !== 'rejected')<form method="post" action="{{ route('leaves.decide', $l) }}" class="flex gap-4">@csrf @if ($l->status === 'pending')<button class="text-accent font-semibold cursor-pointer" name="status" value="approved">{{ __('قبول') }}</button><button class="text-red-700 cursor-pointer" name="status" value="rejected">{{ __('رفض') }}</button>@else<button class="text-red-700 cursor-pointer" name="status" value="rejected" onclick="return confirm({{ Js::from(__('إلغاء الإجازة المقبولة؟')) }})">{{ __('إلغاء') }}</button>@endif</form>@endif @endcan</td></tr>
@empty
<tr><td colspan="8" class="text-muted">{{ __('لا توجد إجازات.') }}</td></tr>
@endforelse
</tbody></table></div>
{{ $leaves->links() }}
@endsection
