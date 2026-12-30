<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
@section('title', __('العمل دون اتصال'))
@include('partials.head')
<script>window.workWords = {{ Js::from(['online' => __('متصل'), 'offline' => __('دون اتصال'), 'login' => __('انتهت جلستك. ادخل بحسابك لإرسال العمليات.'), 'none' => __('جهّز هذا الجهاز مرة واحدة وأنت متصل.'), 'waiting' => __('تنتظر الإرسال: :v1'), 'sent' => __('سُجلت على الخادم: :v1'), 'review' => __('تحتاج إلى مراجعة المدير: :v1'), 'nothing' => __('لا شيء ينتظر الإرسال.'), 'failed' => __('تعذر الإرسال. ستُعاد المحاولة تلقائيًا.'), 'age' => __('آخر تحديث للبيانات: :v1'), 'old' => __('مر على البيانات أكثر من يوم. حدّثها عند الاتصال.'), 'expired' => __('مر على البيانات أكثر من 7 أيام، فتوقف البيع حتى تحدّثها.'), 'noprice' => __('بلا سعر'), 'stock' => __('الموجود: :v1'), 'more' => __('اكتب كلمة أدق، فالنتائج كثيرة.'), 'empty' => __('لا يوجد صنف مطابق.'), 'low' => __('الكمية أكبر من الموجود في الجهاز، وقد تحتاج إلى مراجعة عند الإرسال.'), 'discount' => __('أقصى خصم لك :v1%'), 'wipe' => __('تُمسح بيانات الأصناف والأسعار من هذا الجهاز. هل تتابع؟'), 'wipeno' => __('أرسل العمليات المنتظرة أولًا.'), 'preparing' => __('يجري تجهيز الجهاز…'), 'ready' => __('الجهاز جاهز للعمل دون اتصال.'), 'nocount' => __('لا يوجد جرد مفتوح في هذا الفرع.'), 'receipt' => __('إيصال مؤقت'), 'later' => __('تصدر الفاتورة عند الاتصال'), 'total' => __('الإجمالي'), 'tax' => __('الضريبة'), 'saved' => __('حُفظ البيع :v1 على الجهاز.'), 'remove' => __('حذف'), 'quantity' => __('الكمية'), 'disc' => __('خصم %'), 'price' => __('السعر'), 'add' => __('إضافة'), 'sale' => __('بيع نقدي'), 'counted' => __('كمية جرد')]) }};</script>
<script src="/js/work.js?v={{ filemtime(public_path('js/work.js')) }}" defer></script>
<script src="/js/work-app.js?v={{ filemtime(public_path('js/work-app.js')) }}" defer></script>
</head>
<body class="min-h-screen" data-company="{{ $company->code }}">
<header class="sticky top-0 z-10 bg-side text-side-text px-4 py-3 print:hidden"><div class="mx-auto max-w-4xl flex flex-wrap items-center gap-x-4 gap-y-2">
    @if ($logo)<img src="{{ route('company.icon', [$company->code, 'logo'], false) }}?v={{ $logo }}" alt="" class="h-9 max-w-24 rounded bg-white object-contain p-1">@endif
    <strong class="grow">{{ $name }}</strong>@include('partials.theme')<span id="net" class="rounded-full px-3 py-1 text-sm font-semibold" role="status"></span><a class="underline underline-offset-4 min-h-11 inline-flex items-center" href="/">{{ __('النظام') }}</a></div></header>
@include('partials.staging')
<main class="mx-auto max-w-4xl p-4 space-y-5 print:hidden">
    <h1>{{ __('العمل دون اتصال') }}</h1>
    <section class="card p-4 space-y-2"><p id="state" class="font-semibold"></p><p id="age" class="text-sm text-muted"></p><p id="note" class="text-sm text-amber-800" role="status"></p>
        <div class="flex flex-wrap items-end gap-3"><div id="branch-box" hidden><label class="mb-1 block text-sm" for="branch">{{ __('الفرع') }}</label><select id="branch" class="field"></select></div><button id="sync" class="btn">{{ __('إرسال الآن') }}</button><button id="refresh" class="btn-quiet">{{ __('تحديث البيانات') }}</button><button id="wipe" class="btn-quiet">{{ __('مسح بيانات الجهاز') }}</button></div></section>
    <div id="work" class="space-y-5" hidden>
        <nav class="flex gap-3" role="tablist"><button class="btn" id="tab-sell" role="tab">{{ __('الأصناف والبيع') }}</button><button class="btn-quiet" id="tab-count" role="tab">{{ __('الجرد') }}</button></nav>
        <section id="sell" class="space-y-5"><div class="card p-4"><label class="mb-1.5 block font-semibold" for="q">{{ __('ابحث بالاسم أو الباركود أو رقم القطعة') }}</label><input id="q" class="field" type="search" autocomplete="off"><ul id="found" class="mt-2 divide-y divide-line"></ul></div>
            <form id="cart" class="card p-4 space-y-4" hidden><h2>{{ __('بيع نقدي') }}</h2><ul id="lines" class="divide-y divide-line"></ul><p id="warn" class="text-sm font-semibold text-amber-800" role="status"></p>
                <div class="grid sm:grid-cols-2 gap-4"><div><label class="mb-1 block font-semibold" for="warehouse">{{ __('المستودع') }}</label><select id="warehouse" class="field"></select></div><div><label class="mb-1 block font-semibold" for="account">{{ __('القبض في') }}</label><select id="account" class="field"></select></div></div>
                <dl class="flex flex-wrap gap-x-8 gap-y-1"><div class="flex gap-2"><dt>{{ __('الضريبة') }}</dt><dd id="tax" class="num"></dd></div><div class="flex gap-2 text-lg font-bold"><dt>{{ __('الإجمالي') }}</dt><dd id="total" class="num"></dd></div></dl>
                <div class="flex gap-3"><button class="btn" id="save">{{ __('حفظ البيع') }}</button><button type="button" class="btn-quiet" id="clear">{{ __('إلغاء') }}</button></div></form></section>
        <section id="count" class="card p-4 space-y-4" hidden><p id="count-none" class="text-muted" hidden></p><div id="count-box" class="space-y-4"><div><label class="mb-1 block font-semibold" for="which">{{ __('الجرد') }}</label><select id="which" class="field"></select></div><div><label class="mb-1 block font-semibold" for="cq">{{ __('ابحث بالاسم أو الباركود أو رقم القطعة') }}</label><input id="cq" class="field" type="search" autocomplete="off"></div><p id="progress" class="text-sm text-muted"></p><ul id="count-lines" class="divide-y divide-line"></ul></div></section>
        <section class="card p-4"><h2 class="mb-2">{{ __('على هذا الجهاز') }}</h2><ul id="queue" class="divide-y divide-line"></ul></section>
    </div>
</main>
<section id="receipt" class="hidden print:block p-4" data-company="{{ $name }}"></section>
</body></html>
