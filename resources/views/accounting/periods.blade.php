@extends('layouts.app')
@section('title', 'إقفال الفترات')
@section('content')
<p class="mb-5 max-w-2xl">بعد الإقفال لا يُرحَّل أي قيد بتاريخ الإقفال أو قبله في ذلك الفرع. لكل فرع إقفاله المستقل، ويُسجَّل كل تغيير في سجل العمليات.</p>
<div class="space-y-4">
@foreach ($branches as $b)
    <form method="post" action="{{ route('periods.update') }}" class="card p-5 flex flex-wrap items-end gap-4">
        @csrf @method('put') <input type="hidden" name="branch_id" value="{{ $b->id }}">
        <div class="min-w-44"><h2>{{ $b->name }}</h2><p class="text-muted">@if ($b->closed_through)مقفل حتى <bdi dir="ltr" class="num">{{ $b->closed_through->format('Y-m-d') }}</bdi>@else كل الفترات مفتوحة @endif</p></div>
        <div><label class="mb-1.5 block font-semibold" for="c{{ $b->id }}">إقفال حتى تاريخ</label><input class="field" type="date" id="c{{ $b->id }}" name="closed_through" max="{{ now()->format('Y-m-d') }}" value="{{ $b->closed_through?->format('Y-m-d') }}"></div>
        <button class="btn-quiet">حفظ</button>
    </form>
@endforeach
</div>
<p class="mt-4 text-sm text-muted">لإعادة فتح الفترات، امسح التاريخ أو اختر تاريخًا أقدم ثم احفظ.</p>
@endsection
