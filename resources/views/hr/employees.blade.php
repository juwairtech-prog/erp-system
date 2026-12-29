@extends('layouts.app')
@section('title', __('الموظفون'))
@section('actions')@can('hr.manage')<a class="btn" href="{{ route('employees.create') }}">{{ __('إضافة موظف') }}</a>@endcan @endsection
@section('content')
<form class="mb-5 flex flex-wrap items-end gap-4"><div class="grow max-w-md"><label class="mb-1.5 block font-semibold" for="q">{{ __('بحث') }}</label><input class="field" id="q" name="q" type="search" value="{{ request('q') }}" placeholder="{{ __('الاسم أو الرقم أو المسمى أو القسم') }}"></div><x-check name="left" label="مع من انتهت خدمتهم" :checked="request()->boolean('left')" /><button class="btn-quiet">{{ __('بحث') }}</button></form>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('الاسم') }}</th><th>{{ __('المسمى') }}</th><th>{{ __('القسم') }}</th><th>{{ __('الفرع') }}</th><th>{{ __('التعيين') }}</th>@can('hr.payroll')<th>{{ __('الراتب') }}</th>@endcan<th>{{ __('الحالة') }}</th></tr></thead><tbody>
@forelse ($employees as $e)
<tr><td class="num">{{ $e->number }}</td><td><a class="link" href="{{ route('employees.show', $e) }}">{{ $e->name }}</a></td><td>{{ $e->job_title }}</td><td>{{ $e->department }}</td><td>{{ $e->branch->name }}</td><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ $e->hired_on->format('Y-m-d') }}</bdi></td>@can('hr.payroll')<td class="num whitespace-nowrap">@money($e->salary()) {{ $e->branch->currency_code }}</td>@endcan
<td>@if ($e->left_on && $e->left_on->isPast())<span class="text-muted">{{ __('انتهت خدمته') }}</span>@else<span class="font-semibold text-teal-800">{{ __('يعمل') }}</span>@endif</td></tr>
@empty
<tr><td colspan="8" class="text-muted">{{ __('لا يوجد موظفون مطابقون.') }}</td></tr>
@endforelse
</tbody></table></div>
{{ $employees->links() }}
@endsection
