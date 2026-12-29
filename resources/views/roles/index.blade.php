@extends('layouts.app')
@section('title', 'الأدوار والصلاحيات')
@section('actions')<a class="btn" href="{{ route('roles.create') }}">إضافة دور</a>@endsection
@section('content')
<div class="card overflow-x-auto"><table class="table">
    <thead><tr><th>الدور</th><th>المستخدمون</th><th>الصلاحيات</th><th></th></tr></thead>
    <tbody>
    @foreach ($roles as $r)
        <tr><td class="font-semibold">{{ $r->name }}</td><td class="num">{{ $r->users_count }}</td>
        <td>{{ $r->is_system ? 'كل الصلاحيات' : (collect($r->permissions())->map(fn ($p) => $labels['permissions'][$p] ?? $p)->join('، ') ?: 'بلا صلاحيات') }}</td>
        <td>@if (! $r->is_system && $r->id !== auth()->user()->role_id && auth()->user()->canAssignRole($r))<a class="link" href="{{ route('roles.edit', $r) }}">تعديل<span class="sr-only"> {{ $r->name }}</span></a>@endif</td></tr>
    @endforeach
    </tbody>
</table></div>
@endsection
