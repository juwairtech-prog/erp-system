@extends('layouts.app')
@section('title', 'دليل الحسابات')
@section('actions')@can('accounts.manage')<a class="btn" href="{{ route('accounts.create') }}">إضافة حساب</a>@endcan @endsection
@section('content')
<p class="mb-4 text-muted">دليل واحد لكل الفروع. تُسجَّل القيود على الحسابات الفرعية فقط.</p>
<div class="card overflow-x-auto"><table class="table">
    <thead><tr><th>الرمز</th><th>الحساب</th><th>النوع</th><th>الحالة</th><th></th></tr></thead>
    <tbody>
    @foreach ($tree as [$a, $depth])
        <tr class="{{ $a->is_group ? 'bg-canvas/70' : '' }}"><td class="num">{{ $a->code }}</td>
            <td style="padding-inline-start: {{ 1 + $depth * 1.5 }}rem" class="{{ $a->is_group ? 'font-bold text-ink' : '' }}">
                @if (! $a->is_group && auth()->user()->can('reports.view'))<a class="link" href="{{ route('reports.statement', ['account_id' => $a->id]) }}">{{ $a->name }}</a>@else{{ $a->name }}@endif</td>
            <td>{{ App\Modules\Accounting\Models\Account::TYPES[$a->type] }}</td><td><x-status :active="$a->is_active" /></td>
            <td class="whitespace-nowrap">@can('accounts.manage')<a class="link" href="{{ route('accounts.edit', $a) }}">تعديل<span class="sr-only"> {{ $a->name }}</span></a>@if ($a->is_group) <a class="link ms-3" href="{{ route('accounts.create', ['parent' => $a->id]) }}">إضافة تحته</a>@endif @endcan</td></tr>
    @endforeach
    </tbody>
</table></div>
@endsection
