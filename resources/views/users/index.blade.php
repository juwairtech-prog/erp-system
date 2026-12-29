@extends('layouts.app')
@section('title', 'المستخدمون')
@section('actions')@can('users.manage')<a class="btn" href="{{ route('users.create') }}">إضافة مستخدم</a>@endcan @endsection
@section('content')
<form class="mb-5 flex gap-3 max-w-lg"><label class="sr-only" for="q">بحث بالاسم</label><input class="field" id="q" name="q" type="search" value="{{ request('q') }}" placeholder="الاسم أو اسم المستخدم"><button class="btn-quiet">بحث</button></form>
<div class="card overflow-x-auto"><table class="table">
    <thead><tr><th>الاسم</th><th>اسم المستخدم</th><th>الدور</th><th>الفروع</th><th>الحالة</th><th></th></tr></thead>
    <tbody>
    @forelse ($users as $u)
        <tr><td class="font-semibold">{{ $u->name }}</td><td><bdi>{{ $u->username }}</bdi></td><td>{{ $u->role->name }}</td><td>{{ $u->all_branches ? 'كل الفروع' : $u->branches->pluck('name')->join('، ') }}</td><td><x-status :active="$u->is_active" /></td>
        <td>@if (auth()->user()->canManage($u))<a class="link" href="{{ route('users.edit', $u) }}">تعديل<span class="sr-only"> {{ $u->name }}</span></a>@endif</td></tr>
    @empty
        <tr><td colspan="6" class="text-muted">لا يوجد مستخدم بهذا الاسم.</td></tr>
    @endforelse
    </tbody>
</table></div>
{{ $users->links() }}
@endsection
