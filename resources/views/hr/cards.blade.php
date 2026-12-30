<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
@section('title', $employees->count() === 1 ? __('بطاقة :v1', ['v1' => $employees->first()->name]) : __('بطاقات الموظفين'))
@include('partials.head')
<style>@page { size: {{ $paper === 'card' ? ($style === 'wide' ? '85.6mm 54mm' : '54mm 85.6mm') : ($style === 'wide' ? 'A4 portrait' : 'A4 landscape') }}; margin: 0; }</style>
</head>
<body class="min-h-screen" style="--card: {{ $color }}; --on-card: {{ $on }}">
<header class="print:hidden sticky top-0 z-10 border-b border-line bg-surface px-4 lg:px-8 py-3">
    <div class="flex flex-wrap items-center gap-3"><h1 class="grow text-xl!">@yield('title')</h1>
        <button type="button" class="btn" onclick="window.print()">{{ __('طباعة') }}</button>
        <a class="btn-quiet" href="{{ $back }}">{{ __('رجوع') }}</a></div>
    <nav class="mt-3 flex flex-wrap items-center gap-x-6 gap-y-1" aria-label="{{ __('نوع الطباعة') }}">
        @foreach (['a4' => __('ورق A4 ثم قص وتغليف'), 'card' => __('طابعة بطاقات بلاستيكية')] as $k => $label)<a href="{{ request()->fullUrlWithQuery(['paper' => $k]) }}" class="min-h-11 inline-flex items-center {{ $paper === $k ? 'font-bold text-heading' : 'link' }}" @if ($paper === $k) aria-current="page" @endif>{{ $label }}</a>@endforeach
    </nav>
    <p class="text-sm text-muted">{{ $paper === 'a4' ? __('اطبع بالحجم الفعلي 100% دون «ملاءمة الصفحة». قص حول البطاقة، واطوها من المنتصف ثم غلفها.') : __('كل وجه في صفحة بمقاس البطاقة. اختر الطباعة على الوجهين إن كانت طابعتك تدعمها.') }}</p>
    @php($missing = $employees->whereNull('photo_id'))
    @if ($missing->isNotEmpty())<p class="mt-2 text-sm font-semibold text-amber-800">{{ __('بلا صورة:') }} {{ $missing->pluck('name')->join('، ') }}</p>@endif
</header>
<main class="cards cards-{{ $paper }} card-{{ $style }}">
@foreach ($employees->chunk($paper === 'a4' ? 4 : 1) as $group)
<section class="sheet">
@foreach ($group as $e)
<div class="pair">
    <article class="id-card id-front">
        <div class="id-top">@if ($brand['logo_file'] ?? null)<img src="{{ route('brand', 'logo') }}?v={{ $brand['logo_file'] }}" alt="">@endif<strong>{{ $brand['company_name'] ?? '' }}</strong></div>
        <div class="id-band"></div>
        <div class="id-photo">@if ($e->photo_id)<img src="{{ $e->photoUrl() }}" alt="">@else<span>{{ mb_substr($e->name, 0, 1) }}</span>@endif</div>
        <div class="id-who"><p class="id-name {{ mb_strlen($e->name) > 32 ? 'id-long' : '' }}">{{ $e->name }}</p><p class="id-job">{{ collect([$e->job_title, $e->department])->filter()->join('، ') }}</p></div>
        <div class="id-foot"><p><span>{{ __('الرقم الوظيفي') }}</span><strong class="num">{{ $e->number }}</strong></p><img src="{{ $qr[$e->id] }}" alt="{{ __('رمز التحقق من البطاقة') }}"></div>
    </article>
    <article class="id-card id-back">
        <div class="id-back-top">@if ($brand['logo_file'] ?? null)<img src="{{ route('brand', 'logo') }}?v={{ $brand['logo_file'] }}" alt="">@endif<strong>{{ $brand['company_name'] ?? '' }}</strong>@if ($brand['company_name_en'] ?? null)<span dir="ltr">{{ $brand['company_name_en'] }}</span>@endif</div>
        <div class="id-terms"><p>{{ __('هذه البطاقة ملك للشركة، وتُعاد إليها عند انتهاء الخدمة.') }}</p><p>{{ __('للتأكد من سريانها، امسح الرمز في الوجه الأمامي.') }}</p><p><strong>{{ __('من يجدها يرجى إعادتها إلى:') }}</strong><br>{{ collect([str_contains($a = (string) ($e->branch->address ?: ($brand['company_address'] ?? '')), $e->branch->name) ? null : $e->branch->name, $a])->filter()->join('، ') }} @if ($p = $e->branch->phone ?: ($brand['company_phone'] ?? null))<br><bdi dir="ltr" class="num">{{ $p }}</bdi>@endif</p></div>
        <div class="id-strip"><span>{{ __('تاريخ الإصدار') }} <bdi dir="ltr" class="num">{{ $e->card_issued_on->format('Y-m-d') }}</bdi></span></div>
    </article>
</div>
@endforeach
</section>
@endforeach
</main>
</body>
</html>
