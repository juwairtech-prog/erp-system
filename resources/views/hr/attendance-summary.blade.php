@extends('layouts.app')
@section('title', __('ملخص الحضور - ').$branch->name)
@section('actions')<button type="button" class="btn-quiet print:hidden" onclick="window.print()">{{ __('طباعة') }}</button>@endsection
@section('content')
<form class="mb-5 flex flex-wrap items-end gap-4 print:hidden"><div><label class="mb-1.5 block font-semibold" for="month">{{ __('الشهر') }}</label><input class="field" type="month" id="month" name="month" value="{{ $month }}"></div><button class="btn-quiet">{{ __('عرض') }}</button></form>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('الموظف') }}</th><th>{{ __('غياب بلا عذر') }}</th><th>{{ __('غياب بعذر') }}</th><th>{{ __('تأخير بالدقائق') }}</th><th>{{ __('ساعات إضافية') }}</th></tr></thead><tbody>
@forelse ($employees as $e)@php($t = $totals->get($e->id))<tr><td class="num">{{ $e->number }}</td><td class="font-semibold">{{ $e->name }}</td><td class="num {{ ($t->unexcused ?? 0) > 0 ? 'text-red-700 font-semibold' : '' }}">{{ (int) ($t->unexcused ?? 0) }}</td><td class="num">{{ (int) ($t->excused ?? 0) }}</td><td class="num">{{ (int) ($t->late ?? 0) }}</td><td class="num">{{ (float) ($t->overtime ?? 0) }}</td></tr>
@empty<tr><td colspan="6" class="text-muted">{{ __('لا يوجد موظفون في هذا الفرع.') }}</td></tr>@endforelse
</tbody></table></div>
@endsection
