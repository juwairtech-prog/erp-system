@extends('layouts.app')
@section('title', __('الدوام وأجهزة البصمة - ').$branch->name)
@section('content')
@php($manage = auth()->user()->can('hr.manage'))
<section class="card p-6 mb-6"><h2 class="mb-1">{{ __('احتساب الحضور من البصمات') }}</h2><p class="mb-4 text-muted">{{ __('يحسب الغياب والتأخير والإضافي للموظفين المرتبطين بالجهاز. ما سجلته بيدك لا يتغير، واليوم الذي لم تصل فيه أي بصمة للفرع لا يُحسب.') }}</p>
<div class="grid lg:grid-cols-2 gap-6">
<form method="post" action="{{ route('attendance.calculate') }}" class="flex flex-wrap items-end gap-4">@csrf <input type="hidden" name="branch_id" value="{{ $branch->id }}"><x-input name="from" label="من تاريخ" type="date" :value="now()->startOfMonth()->format('Y-m-d')" required /><x-input name="to" label="إلى تاريخ" type="date" :value="now()->format('Y-m-d')" required /><button class="btn">{{ __('احتساب الحضور') }}</button></form>
<form method="post" action="{{ route('attendance.import') }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-4">@csrf <input type="hidden" name="branch_id" value="{{ $branch->id }}"><div><label class="mb-1.5 block font-semibold" for="file">{{ __('ملف بصمات من الجهاز') }}</label><input class="field py-2" type="file" id="file" name="file" accept=".dat,.txt,.csv" required></div><button class="btn-quiet">{{ __('رفع الملف') }}</button></form>
</div></section>
<div class="grid lg:grid-cols-2 gap-6 items-start">
<section class="card p-6 space-y-5"><h2>{{ __('أوقات الدوام') }}</h2>
    @foreach ($shifts as $s)<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line pb-3"><p><strong>{{ $s->name }}</strong> <bdi dir="ltr" class="num">{{ substr($s->starts_at, 0, 5) }} - {{ substr($s->ends_at, 0, 5) }}</bdi><span class="block text-sm text-muted">{{ __('الراحة') }}: {{ collect($s->off())->map(fn ($d) => __(App\Modules\HR\Models\Shift::DAYS[$d]))->join('، ') ?: __('لا يوجد') }}، {{ __('سماح :v1 دقيقة', ['v1' => $s->grace_minutes]) }}@if ($s->counts_overtime)، {{ __('يُحسب الإضافي') }}@endif</span></p>@if ($manage)<form method="post" action="{{ route('attendance.shift.delete', $s) }}">@csrf @method('delete')<button class="text-red-700 cursor-pointer min-h-11">{{ __('حذف') }}</button></form>@endif</div>@endforeach
    @if ($manage)<form method="post" action="{{ route('attendance.shift') }}" class="grid sm:grid-cols-2 gap-4">@csrf
        <div class="sm:col-span-2"><x-input name="name" label="اسم الدوام" required placeholder="{{ __('الدوام الرسمي') }}" /></div>
        <x-input name="starts_at" label="بداية الدوام" type="time" value="08:00" required /><x-input name="ends_at" label="نهاية الدوام" type="time" value="17:00" required />
        <x-input name="grace_minutes" label="دقائق السماح" value="15" required inputmode="numeric" dir="ltr" hint="من تأخر أكثر منها يُحسب تأخيره كاملًا." />
        <div class="self-center"><x-check name="counts_overtime" label="احسب العمل بعد الدوام إضافيًا" /></div>
        <fieldset class="sm:col-span-2"><legend class="mb-1 font-semibold">{{ __('أيام الراحة') }}</legend><div class="flex flex-wrap gap-x-5">@foreach (App\Modules\HR\Models\Shift::DAYS as $k => $d)<x-check name="off_days[]" :value="$k" :label="$d" :checked="in_array((string) $k, array_map('strval', old('off_days', ['5'])), true)" />@endforeach</div></fieldset>
        <div><button class="btn-quiet">{{ __('إضافة الدوام') }}</button></div></form>@endif
</section>
<div class="space-y-6">
<section class="card p-6 space-y-5"><h2>{{ __('أجهزة البصمة') }}</h2>
    @foreach ($devices as $d)<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line pb-3"><p><strong>{{ $d->name }}</strong> <bdi dir="ltr" class="num text-muted">{{ $d->serial }}</bdi><span class="block text-sm {{ $d->last_seen_at?->gt(now()->subMinutes(15)) ? 'text-teal-800' : 'text-amber-800' }}">{{ $d->last_seen_at ? __('آخر اتصال: :v1', ['v1' => $d->last_seen_at->format('Y-m-d H:i')]) : __('لم يتصل بعد') }}</span></p>@if ($manage)<form method="post" action="{{ route('attendance.device.delete', $d) }}">@csrf @method('delete')<button class="text-red-700 cursor-pointer min-h-11">{{ __('حذف') }}</button></form>@endif</div>@endforeach
    @if ($manage)<form method="post" action="{{ route('attendance.device') }}" class="grid sm:grid-cols-2 gap-4">@csrf <input type="hidden" name="branch_id" value="{{ $branch->id }}"><x-input name="name" label="اسم الجهاز" required placeholder="{{ __('المدخل الرئيسي') }}" /><x-input name="serial" label="الرقم التسلسلي" required dir="ltr" hint="من قائمة معلومات الجهاز." /><div><button class="btn-quiet">{{ __('إضافة الجهاز') }}</button></div></form>@endif
    <p class="text-muted">{{ __('في الجهاز افتح إعداد الخادم السحابي (ADMS)، وفعّل اسم النطاق وHTTPS، واكتب:') }} <bdi dir="ltr" class="font-semibold text-heading">{{ request()->getSchemeAndHttpHost() }}</bdi>. {{ __('يعمل مع أجهزة ZKTeco وما يوافقها. وغيرها ارفع ملف بصماته من الأعلى.') }}</p>
</section>
<section class="card p-6 space-y-5"><h2>{{ __('العطل الرسمية') }}</h2>
    @foreach ($holidays as $h)<div class="flex flex-wrap items-center justify-between gap-3 border-b border-line pb-2"><p>{{ $h->name }} <bdi dir="ltr" class="num text-muted">{{ $h->from_date->format('Y-m-d') }}</bdi> {{ __('إلى') }} <bdi dir="ltr" class="num text-muted">{{ $h->to_date->format('Y-m-d') }}</bdi>@unless ($h->branch_id) <span class="text-sm text-muted">{{ __('كل الفروع') }}</span>@endunless</p>@if ($manage)<form method="post" action="{{ route('attendance.holiday.delete', $h) }}">@csrf @method('delete')<button class="text-red-700 cursor-pointer min-h-11">{{ __('حذف') }}</button></form>@endif</div>@endforeach
    @if ($manage)<form method="post" action="{{ route('attendance.holiday') }}" class="grid sm:grid-cols-2 gap-4">@csrf<div class="sm:col-span-2"><x-input name="name" label="المناسبة" required /></div><x-input name="from_date" label="من تاريخ" type="date" required /><x-input name="to_date" label="إلى تاريخ" type="date" required />@if (auth()->user()->all_branches)<x-check name="all" label="لكل الفروع" :checked="true" />@endif<div class="sm:col-span-2"><button class="btn-quiet">{{ __('إضافة العطلة') }}</button></div></form>@endif
</section>
</div>
</div>
@if ($employees->isNotEmpty())
<form method="post" action="{{ route('attendance.people') }}" class="card mt-6 overflow-x-auto">@csrf<h2 class="px-4 pt-4">{{ __('الموظفون في الجهاز') }}</h2><p class="px-4 pb-2 text-muted">{{ __('لا يُحسب حضور الموظف تلقائيًا إلا إذا كُتب رقمه في الجهاز وحُدد دوامه.') }} @if ($unknown->isNotEmpty())<span class="text-amber-800">{{ __('أرقام وصلت بصماتها ولا صاحب لها:') }} <bdi dir="ltr">{{ $unknown->join(', ') }}</bdi></span>@endif</p>
<table class="table"><thead><tr><th>{{ __('الموظف') }}</th><th>{{ __('رقمه في جهاز البصمة') }}</th><th>{{ __('الدوام') }}</th></tr></thead><tbody>
@foreach ($employees as $e)<tr><td class="font-semibold">{{ $e->number }} - {{ $e->name }}</td><td><input class="field w-32!" name="people[{{ $e->id }}][device_code]" value="{{ old("people.$e->id.device_code", $e->device_code) }}" dir="ltr" maxlength="24" @disabled(! $manage) aria-label="{{ __('رقم الجهاز ').$e->name }}"></td><td><select class="field w-48!" name="people[{{ $e->id }}][shift_id]" @disabled(! $manage) aria-label="{{ __('دوام ').$e->name }}"><option value="">{{ __('بلا دوام محدد') }}</option>@foreach ($shifts as $s)<option value="{{ $s->id }}" @selected($e->shift_id === $s->id)>{{ $s->name }}</option>@endforeach</select></td></tr>@endforeach
</tbody></table>@if ($manage)<p class="p-4"><button class="btn">{{ __('حفظ أرقام الموظفين ودوامهم') }}</button></p>@endif</form>
@endif
@endsection
