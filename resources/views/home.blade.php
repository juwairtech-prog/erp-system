@extends('layouts.app')
@section('title', __('الرئيسية'))
@section('content')
<section class="card overflow-x-auto">
    <h2 class="px-4 pt-4 pb-2">{{ __('فروعك (') }}<span class="num">{{ $branches->count() }}</span>)</h2>
    <table class="table">
        <thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('الفرع') }}</th><th>{{ __('البلد') }}</th><th>{{ __('العملة') }}</th><th>{{ __('الضريبة') }}</th></tr></thead>
        <tbody>
        @foreach ($branches as $b)
            <tr><td class="num">{{ $b->number }}</td><td class="font-semibold">{{ $b->name }}</td><td>{{ __($b->country->name) }}</td><td>{{ __($b->currency->name) }}</td><td><bdi class="num">{{ (float) $b->tax_rate }}%</bdi></td></tr>
        @endforeach
        </tbody>
    </table>
</section>
@if ($usersCount !== null)
    <p class="mt-5">{{ __('المستخدمون النشطون:') }} <a class="link num" href="{{ route('users.index') }}">{{ $usersCount }}</a></p>
@endif
@if ($logs !== null)
    <section class="mt-6 card overflow-x-auto">
        <div class="px-4 pt-4 pb-2 flex justify-between gap-3"><h2>{{ __('آخر العمليات') }}</h2><a class="link" href="{{ route('audit.index') }}">{{ __('السجل كاملًا') }}</a></div>
        @include('partials.logs', ['logs' => $logs, 'details' => false])
    </section>
@endif
@endsection
