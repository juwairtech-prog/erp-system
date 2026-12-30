@extends('layouts.app')
@section('title', __('الرئيسية'))
@section('content')
@if ($sales)
<div class="mb-6 grid sm:grid-cols-2 gap-5">
    @foreach (['today' => __('مبيعات اليوم'), 'month' => __('مبيعات هذا الشهر')] as $k => $label)<section class="card p-4"><h2 class="mb-1">{{ $label }}</h2>@foreach ($sales as $code => $v)<p class="text-xl font-bold text-heading"><bdi dir="ltr" class="num">@money($v[$k]) {{ $code }}</bdi></p>@endforeach<p class="text-sm text-muted">{{ __('بعد المرتجعات وقبل الضريبة') }}</p></section>@endforeach
</div>
@endif
@if ($tasks)
<section class="card mb-6"><h2 class="px-4 pt-4 pb-2">{{ __('يحتاج إلى متابعتك') }}</h2><ul class="pb-3">@foreach ($tasks as [$label, $count, $url])<li><a class="flex justify-between gap-4 px-4 py-2 hover:bg-canvas" href="{{ $url }}"><span class="link">{{ $label }}</span><strong class="num">{{ $count }}</strong></a></li>@endforeach</ul></section>
@endif
<section class="card overflow-x-auto">
    <h2 class="px-4 pt-4 pb-2">{{ __('فروعك (') }}<span class="num">{{ $branches->count() }}</span>)</h2>
    <table class="table">
        <thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('الفرع') }}</th><th>{{ __('البلد') }}</th><th>{{ __('العملة') }}</th><th>{{ __('الضريبة') }}</th></tr></thead>
        <tbody>
        @foreach ($branches as $b)
            <tr><td class="num">{{ $b->number }}</td><td class="font-semibold">{{ $b->name }}</td><td>{{ __($b->country->name) }}</td><td>{{ __($b->currency->name) }}</td><td><bdi class="num">{{ $b->currentTax() }}%</bdi></td></tr>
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
