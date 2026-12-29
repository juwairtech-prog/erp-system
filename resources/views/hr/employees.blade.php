@extends('layouts.app')
@section('title', __('الموظفون'))
@section('actions')@can('hr.manage')<a class="btn" href="{{ route('employees.create') }}">{{ __('إضافة موظف') }}</a>@endcan @endsection
@section('content')
<form class="mb-5 flex flex-wrap items-end gap-4"><div class="grow max-w-md"><label class="mb-1.5 block font-semibold" for="q">{{ __('بحث') }}</label><input class="field" id="q" name="q" type="search" value="{{ request('q') }}" placeholder="{{ __('الاسم أو الرقم أو المسمى أو القسم') }}"></div><x-check name="left" label="مع من انتهت خدمتهم" :checked="request()->boolean('left')" /><button class="btn-quiet">{{ __('بحث') }}</button></form>
@can('hr.manage')<form method="post" action="{{ route('employees.cards.issue') }}">@csrf @endcan
<div class="card overflow-x-auto"><table class="table [&_td]:align-middle"><thead><tr>@can('hr.manage')<th class="w-10"><input type="checkbox" class="check" id="all" aria-label="{{ __('تحديد الكل') }}"></th>@endcan<th>{{ __('الرقم') }}</th><th>{{ __('الاسم') }}</th><th>{{ __('المسمى') }}</th><th>{{ __('القسم') }}</th><th>{{ __('الفرع') }}</th><th>{{ __('التعيين') }}</th>@can('hr.payroll')<th>{{ __('الراتب') }}</th>@endcan<th>{{ __('الحالة') }}</th></tr></thead><tbody>
@forelse ($employees as $e)
<tr>@can('hr.manage')<td>@if ($e->isWorking())<input type="checkbox" class="check" name="ids[]" value="{{ $e->id }}" aria-label="{{ $e->name }}">@endif</td>@endcan<td class="num">{{ $e->number }}</td><td><span class="flex items-center gap-3"><x-avatar :employee="$e" /><a class="link" href="{{ route('employees.show', $e) }}">{{ $e->name }}</a></span></td><td>{{ $e->job_title }}</td><td>{{ $e->department }}</td><td>{{ $e->branch->name }}</td><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ $e->hired_on->format('Y-m-d') }}</bdi></td>@can('hr.payroll')<td class="num whitespace-nowrap">@money($e->salary()) {{ $e->branch->currency_code }}</td>@endcan
<td>@if ($e->left_on && $e->left_on->isPast())<span class="text-muted">{{ __('انتهت خدمته') }}</span>@else<span class="font-semibold text-teal-800">{{ __('يعمل') }}</span>@endif</td></tr>
@empty
<tr><td colspan="9" class="text-muted">{{ __('لا يوجد موظفون مطابقون.') }}</td></tr>
@endforelse
</tbody></table></div>
@can('hr.manage')<div class="mt-4 flex flex-wrap items-center gap-3"><button class="btn-quiet" id="cards" disabled>{{ __('طباعة بطاقات المحددين') }}</button><span class="text-sm text-muted" id="picked">{{ __('حدد الموظفين لطباعة بطاقاتهم.') }}</span></div></form>
<script>
    const boxes = [...document.querySelectorAll('[name="ids[]"]')], all = document.getElementById('all');
    const count = () => { const n = boxes.filter(b => b.checked).length; document.getElementById('cards').disabled = !n; document.getElementById('picked').hidden = !!n; all.checked = n && n === boxes.length; };
    all.addEventListener('change', () => { boxes.forEach(b => b.checked = all.checked); count(); }); boxes.forEach(b => b.addEventListener('change', count)); count();
</script>@endcan
{{ $employees->links() }}
@endsection
