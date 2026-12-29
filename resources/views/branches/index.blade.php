@extends('layouts.app')
@section('title', 'الفروع')
@section('actions')@can('branches.manage')<a class="btn" href="{{ route('branches.create') }}">إضافة فرع</a>@endcan @endsection
@section('content')
<div class="card overflow-x-auto"><table class="table">
    <thead><tr><th>الرقم</th><th>الاسم</th><th>البلد</th><th>العملة</th><th>الضريبة</th><th>الرقم الضريبي</th><th>الحالة</th>@can('branches.manage')<th></th>@endcan</tr></thead>
    <tbody>
    @foreach ($branches as $b)
        <tr><td class="num">{{ $b->number }}</td><td class="font-semibold">{{ $b->name }}</td><td>{{ $b->country->name }}</td><td>{{ $b->currency->name }}</td><td><bdi class="num">{{ (float) $b->tax_rate }}%</bdi></td><td class="num">{{ $b->tax_number ?? 'غير مسجل' }}</td><td><x-status :active="$b->is_active" /></td>
        @can('branches.manage')<td><a class="link" href="{{ route('branches.edit', $b) }}">تعديل<span class="sr-only"> {{ $b->name }}</span></a></td>@endcan</tr>
    @endforeach
    </tbody>
</table></div>
@endsection
