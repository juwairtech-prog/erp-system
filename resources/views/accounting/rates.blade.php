@extends('layouts.app')
@section('title', 'أسعار الصرف')
@section('content')
@if ($branch)
<form method="post" action="{{ route('rates.store') }}" class="card p-6 mb-6 max-w-3xl grid sm:grid-cols-3 gap-5 items-start">
    @csrf <input type="hidden" name="branch_id" value="{{ $branch->id }}">
    <x-select name="currency_code" label="العملة" :options="$currencies->where('code', '!=', $branch->currency_code)->pluck('name', 'code')" />
    <x-input name="rate" :label="'قيمة الوحدة بعملة '.$branch->name" required inputmode="decimal" dir="ltr" :hint="'كم '.$branch->currency->name.' مقابل وحدة واحدة.'" />
    <x-input name="effective_date" label="يسري من تاريخ" type="date" required :value="now()->format('Y-m-d')" />
    <button class="btn sm:justify-self-start">حفظ السعر</button>
</form>
@else
<p class="mb-5">سعر الصرف خاص بكل فرع. اختر الفرع من أعلى الصفحة لإدخال سعر جديد.</p>
@endif
<div class="card overflow-x-auto"><table class="table">
    <thead><tr><th>يسري من</th><th>الفرع</th><th>العملة</th><th>السعر</th></tr></thead>
    <tbody>
    @forelse ($rates as $r)
        <tr><td class="num"><bdi dir="ltr">{{ $r->effective_date->format('Y-m-d') }}</bdi></td><td>{{ $r->branch->name }}</td><td>{{ $r->currency->name }}</td><td><span class="num">{{ (float) $r->rate }}</span> {{ $r->branch->currency->name }}</td></tr>
    @empty
        <tr><td colspan="4" class="text-muted">لم تُدخل أسعار بعد.</td></tr>
    @endforelse
    </tbody>
</table></div>
{{ $rates->links() }}
@endsection
