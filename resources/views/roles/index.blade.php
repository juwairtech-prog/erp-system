@extends('layouts.app')
@section('title', __('الأدوار والصلاحيات'))
@section('actions')<a class="btn" href="{{ route('roles.create') }}">{{ __('إضافة دور') }}</a>@endsection
@section('content')
<div class="card overflow-x-auto"><table class="table">
    <thead><tr><th>{{ __('الدور') }}</th><th>{{ __('المستخدمون') }}</th><th>{{ __('الصلاحيات') }}</th><th></th></tr></thead>
    <tbody>
    @foreach ($roles as $r)
        <tr><td class="font-semibold">{{ __($r->name) }}</td><td class="num">{{ $r->users_count }}</td>
        <td>{{ $r->is_system ? __('كل الصلاحيات') : (collect($r->permissions())->map(fn ($p) => __($labels['permissions'][$p] ?? $p))->join('، ') ?: __('بلا صلاحيات')) }}</td>
        <td>@if (! $r->is_system && $r->id !== auth()->user()->role_id && auth()->user()->canAssignRole($r))<a class="link" href="{{ route('roles.edit', $r) }}">{{ __('تعديل') }}<span class="sr-only"> {{ __($r->name) }}</span></a>@endif</td></tr>
    @endforeach
    </tbody>
</table></div>
@endsection
