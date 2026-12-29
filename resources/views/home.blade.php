@extends('layouts.app')
@section('title', 'الرئيسية')
@section('content')
<section class="card overflow-x-auto">
    <h2 class="px-4 pt-4 pb-2">فروعك (<span class="num">{{ $branches->count() }}</span>)</h2>
    <table class="table">
        <thead><tr><th>الرقم</th><th>الفرع</th><th>البلد</th><th>العملة</th><th>الضريبة</th></tr></thead>
        <tbody>
        @foreach ($branches as $b)
            <tr><td class="num">{{ $b->number }}</td><td class="font-semibold">{{ $b->name }}</td><td>{{ $b->country->name }}</td><td>{{ $b->currency->name }}</td><td><bdi class="num">{{ (float) $b->tax_rate }}%</bdi></td></tr>
        @endforeach
        </tbody>
    </table>
</section>
@if ($usersCount !== null)
    <p class="mt-5">المستخدمون النشطون: <a class="link num" href="{{ route('users.index') }}">{{ $usersCount }}</a></p>
@endif
@if ($logs !== null)
    <section class="mt-6 card overflow-x-auto">
        <div class="px-4 pt-4 pb-2 flex justify-between gap-3"><h2>آخر العمليات</h2><a class="link" href="{{ route('audit.index') }}">السجل كاملًا</a></div>
        @include('partials.logs', ['logs' => $logs, 'details' => false])
    </section>
@endif
@endsection
