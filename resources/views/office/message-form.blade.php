@extends('layouts.app')
@section('title', __('رسالة جديدة'))
@section('content')
@php($audience = old('audience', request('audience', 'people')))
<form method="post" action="{{ route('messages.store') }}" enctype="multipart/form-data" class="card p-6 max-w-3xl space-y-5">@csrf
    <x-select name="audience" label="إلى" :value="$audience" :options="['people' => __('أشخاص أختارهم'), 'department' => __('قسم كامل')] + (auth()->user()->can('messages.all') ? ['branch' => __('موظفو فروعي'), 'all' => __('كل الموظفين')] : [])" />
    <div data-for="people"><label class="mb-1.5 block font-semibold" for="find">{{ __('الأشخاص') }}</label>
        <input class="field mb-2" type="search" id="find" placeholder="{{ __('ابحث بالاسم أو القسم') }}">
        <div class="max-h-56 overflow-y-auto rounded-md border border-line px-3" id="people">@forelse ($users as $u)@php($about = collect([$u->employee?->job_title, $u->employee?->department])->filter()->join('، ') ?: __($u->role->name))<div class="flex items-center gap-3" data-name="{{ $u->name }} {{ $about }}"><x-avatar :user="$u" /><x-check name="to[]" :value="$u->id" :label="$u->name" :hint="$about" :checked="in_array($u->id, array_map('intval', (array) old('to', request('to', []))), true)" /></div>@empty<p class="py-3 text-muted">{{ __('لا يوجد مستخدمون آخرون بعد.') }}</p>@endforelse</div></div>
    <div data-for="department">@if ($departments->isEmpty())<p class="text-amber-800">{{ __('لا يوجد قسم فيه موظفون لهم حسابات. يُكتب القسم في ملف الموظف.') }}</p>@else<x-select name="department" label="القسم" :options="$departments->combine($departments)" />@endif</div>
    <x-input name="subject" label="الموضوع" required maxlength="150" />
    <x-area name="body" label="الرسالة" required rows="8" />
    <x-files />
    @if ($email)<x-check name="email" label="أرسل نسخة إلى بريدهم الإلكتروني" hint="لمن سُجل بريده في ملفه، ودون المرفقات." :checked="(bool) old('email')" />@endif
    <button class="btn">{{ __('إرسال') }}</button>
</form>
<script>
    const pick = document.getElementById('audience'), sync = () => document.querySelectorAll('[data-for]').forEach(d => { d.hidden = d.dataset.for !== pick.value; d.querySelectorAll('input,select').forEach(i => i.disabled = d.hidden); });
    pick.addEventListener('change', sync); sync();
    document.getElementById('find').addEventListener('input', (e) => document.querySelectorAll('#people [data-name]').forEach(d => d.hidden = !d.dataset.name.includes(e.target.value.trim())));
</script>
@endsection
