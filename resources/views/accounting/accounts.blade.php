@extends('layouts.app')
@section('title', __('دليل الحسابات'))
@section('actions')@can('accounts.manage')<a class="btn" href="{{ route('accounts.create') }}">{{ __('إضافة حساب') }}</a>@endcan @endsection
@section('content')
<p class="mb-4 text-muted">{{ __('دليل واحد لكل الفروع. تُسجَّل القيود على الحسابات الفرعية فقط.') }}</p>
<div class="card overflow-x-auto"><table class="table">
    <thead><tr><th>{{ __('الرمز') }}</th><th>{{ __('الحساب') }}</th><th>{{ __('النوع') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
    <tbody>
    @foreach ($tree as [$a, $depth])
        <tr class="{{ $a->is_group ? 'bg-canvas/70' : '' }}"><td class="num">{{ $a->code }}</td>
            <td style="padding-inline-start: {{ 1 + $depth * 1.5 }}rem" class="{{ $a->is_group ? 'font-bold text-heading' : '' }}">
                @if (! $a->is_group && auth()->user()->can('reports.view'))<a class="link" href="{{ route('reports.statement', ['account_id' => $a->id]) }}">{{ __($a->name) }}</a>@else{{ __($a->name) }}@endif</td>
            <td>{{ __(App\Modules\Accounting\Models\Account::TYPES[$a->type]) }}</td><td><x-status :active="$a->is_active" /></td>
            <td class="whitespace-nowrap">@can('accounts.manage')<a class="link" href="{{ route('accounts.edit', $a) }}">{{ __('تعديل') }}<span class="sr-only"> {{ __($a->name) }}</span></a>@if ($a->is_group) <a class="link ms-3" href="{{ route('accounts.create', ['parent' => $a->id]) }}">{{ __('إضافة تحته') }}</a>@endif @endcan</td></tr>
    @endforeach
    </tbody>
</table></div>
@endsection
