@extends('layouts.app')
@section('title', __('لوحة :v1', ['v1' => __(App\Modules\Reports\Services\Dashboards::ALL[$section][1])]))
@section('actions')<button type="button" class="btn-quiet print:hidden" onclick="window.print()">{{ __('طباعة') }}</button>@endsection
@section('content')
<form class="mb-5 flex flex-wrap items-end gap-3 print:hidden">
    @if (count($codes) > 1)<div><label class="mb-1.5 block font-semibold" for="currency">{{ __('العملة') }}</label><select class="field" id="currency" name="currency" onchange="this.form.submit()">@foreach ($codes as $c)<option @selected($c === $code)>{{ $c }}</option>@endforeach</select></div>@endif
    <div><label class="mb-1.5 block font-semibold" for="period">{{ __('المدة') }}</label><select class="field" id="period" name="period" onchange="this.value === 'custom' ? document.getElementById('custom').hidden = false : this.form.submit()">@foreach (App\Modules\Reports\Http\Controllers\DashboardController::PERIODS as $k => $label)<option value="{{ $k }}" @selected($k === $period)>{{ __($label) }}</option>@endforeach</select></div>
    <div id="custom" class="flex flex-wrap items-end gap-3" @unless ($period === 'custom') hidden @endunless><div><label class="mb-1.5 block font-semibold" for="from">{{ __('من تاريخ') }}</label><input class="field" type="date" id="from" name="from" value="{{ $from }}"></div><div><label class="mb-1.5 block font-semibold" for="to">{{ __('إلى تاريخ') }}</label><input class="field" type="date" id="to" name="to" value="{{ $to }}"></div><button class="btn">{{ __('عرض') }}</button></div>
</form>
<p class="mb-4 text-muted">{{ $branch?->name ?? __('كل الفروع') }}، {{ __('من') }} <bdi dir="ltr" class="num">{{ $from }}</bdi> {{ __('إلى') }} <bdi dir="ltr" class="num">{{ $to }}</bdi>. {{ __('المبالغ بعملة :v1، وقبل الضريبة في المبيعات والمشتريات.', ['v1' => $code]) }}</p>
<dl class="mb-6 grid grid-cols-2 lg:grid-cols-4 gap-4">@foreach ($stats as $s)<x-stat :stat="$s" />@endforeach</dl>
<div class="space-y-6">@foreach ($columns as $c)<x-columns :chart="$c" />@endforeach
<div class="grid lg:grid-cols-2 gap-6 items-start">@foreach ($lists as $l)<x-ranking :title="$l['title']" :rows="$l['rows']" :format="$l['format']" />@endforeach</div></div>
@endsection
