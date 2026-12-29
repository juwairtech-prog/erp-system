@extends('layouts.app')
@section('title', __('المستخدمون'))
@section('actions')@can('users.manage')<a class="btn" href="{{ route('users.create') }}">{{ __('إضافة مستخدم') }}</a>@endcan @endsection
@section('content')
<form class="mb-5 flex gap-3 max-w-lg"><label class="sr-only" for="q">{{ __('بحث بالاسم') }}</label><input class="field" id="q" name="q" type="search" value="{{ request('q') }}" placeholder="{{ __('الاسم أو اسم المستخدم') }}"><button class="btn-quiet">{{ __('بحث') }}</button></form>
<div class="card overflow-x-auto"><table class="table">
    <thead><tr><th>{{ __('الاسم') }}</th><th>{{ __('اسم المستخدم') }}</th><th>{{ __('الدور') }}</th><th>{{ __('الفروع') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
    <tbody>
    @forelse ($users as $u)
        <tr><td class="font-semibold">@if ($u->employee && auth()->user()->can('hr.view'))<a class="link" href="{{ route('employees.show', $u->employee) }}">{{ $u->name }}</a>@else{{ $u->name }}@endif</td><td><bdi>{{ $u->username }}</bdi></td><td>{{ __($u->role->name) }}</td><td>{{ $u->all_branches ? __('كل الفروع') : $u->branches->pluck('name')->join('، ') }}</td><td><x-status :active="$u->is_active" /></td>
        <td>@if (auth()->user()->canManage($u))<a class="link" href="{{ route('users.edit', $u) }}">{{ __('تعديل') }}<span class="sr-only"> {{ $u->name }}</span></a>@endif</td></tr>
    @empty
        <tr><td colspan="6" class="text-muted">{{ __('لا يوجد مستخدم بهذا الاسم.') }}</td></tr>
    @endforelse
    </tbody>
</table></div>
{{ $users->links() }}
@endsection
