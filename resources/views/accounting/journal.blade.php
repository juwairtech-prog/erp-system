@extends('layouts.app')
@section('title', 'القيود اليومية')
@section('actions')@can('journal.create')<a class="btn" href="{{ route('journal.create') }}">إضافة قيد</a>@endcan @endsection
@section('content')
<form class="mb-5 flex flex-wrap items-end gap-4">
    <div><label class="mb-1.5 block font-semibold" for="q">الرقم أو البيان</label><input class="field" type="search" id="q" name="q" value="{{ request('q') }}"></div>
    <div><label class="mb-1.5 block font-semibold" for="status">الحالة</label><select class="field" id="status" name="status"><option value="">الكل</option><option value="draft" @selected(request('status') === 'draft')>مسودة</option><option value="posted" @selected(request('status') === 'posted')>مرحّل</option></select></div>
    <div><label class="mb-1.5 block font-semibold" for="from">من تاريخ</label><input class="field" type="date" id="from" name="from" value="{{ request('from') }}"></div>
    <div><label class="mb-1.5 block font-semibold" for="to">إلى تاريخ</label><input class="field" type="date" id="to" name="to" value="{{ request('to') }}"></div>
    <button class="btn-quiet">بحث</button>
</form>
<div class="card overflow-x-auto"><table class="table">
    <thead><tr><th>الرقم</th><th>التاريخ</th><th>البيان</th><th>الفرع</th><th>المبلغ</th><th>الحالة</th></tr></thead>
    <tbody>
    @forelse ($entries as $e)
        <tr><td class="num whitespace-nowrap"><a class="link" href="{{ route('journal.show', $e) }}"><bdi dir="ltr">{{ $e->number ?? 'مسودة '.$e->id }}</bdi></a></td><td class="num whitespace-nowrap"><bdi dir="ltr">{{ $e->date->format('Y-m-d') }}</bdi></td><td>{{ $e->description }}</td><td>{{ $e->branch->name }}</td><td class="num whitespace-nowrap">{{ number_format((float) $e->total, 2) }} {{ $e->branch->currency_code }}</td><td class="{{ $e->isPosted() ? 'text-teal-800' : 'text-amber-800' }} font-semibold">{{ $e->isPosted() ? 'مرحّل' : 'مسودة' }}</td></tr>
    @empty
        <tr><td colspan="6" class="text-muted">لا توجد قيود مطابقة.</td></tr>
    @endforelse
    </tbody>
</table></div>
{{ $entries->links() }}
@endsection
