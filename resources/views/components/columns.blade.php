{{-- أعمدة عبر الزمن، سلسلة أو اثنتان. القيمة عند المرور أو اللمس، والأرقام كلها في الجدول أسفلها --}}
@props(['chart'])
@php($all = array_merge(...array_column($chart['series'], 'values')) ?: [0])
@php($top = max(0, ...$all))
@php($low = min(0, ...$all))
@php($span = ($top - $low) ?: 1)
@php($n = count($chart['keys']))
@php($step = max(1, (int) ceil($n / 8)))
@php($short = fn ($k) => strlen($k) === 10 ? (int) substr($k, 8) : substr($k, 2))
<section class="card p-5"><div class="mb-4 flex flex-wrap items-center justify-between gap-x-6 gap-y-1"><h2>{{ __($chart['title']) }}</h2>@if (count($chart['series']) > 1)<ul class="flex flex-wrap gap-x-5 text-sm">@foreach ($chart['series'] as $i => $s)<li class="flex items-center gap-2"><span class="size-3 rounded-sm chart-{{ $i + 1 }}" aria-hidden="true"></span>{{ __($s['name']) }}</li>@endforeach</ul>@endif</div>
@if ($top == 0 && $low == 0)<p class="text-muted">{{ __('لا توجد حركة في هذه المدة.') }}</p>@else
<div class="chart" dir="ltr" aria-hidden="true">
    <span class="chart-max num">{{ number_format($top) }}</span>
    <div class="chart-plot">@if ($low < 0)<span class="chart-zero" style="bottom: {{ -$low / $span * 100 }}%"></span>@endif
    @foreach ($chart['keys'] as $k => $key)<div class="chart-slot" tabindex="-1">@foreach ($chart['series'] as $i => $s)@php($v = $s['values'][$k])<span class="chart-{{ $v < 0 ? 'low' : $i + 1 }}" style="height: {{ round(abs($v) / $span * 100, 2) }}%; bottom: {{ round(($v < 0 ? $v - $low : -$low) / $span * 100, 2) }}%"></span>@endforeach
        <span class="chart-tip {{ $k > $n / 2 ? 'right-0' : 'left-0' }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}"><bdi dir="ltr" class="num">{{ $key }}</bdi>@foreach ($chart['series'] as $s)<br>{{ count($chart['series']) > 1 ? __($s['name']).': ' : '' }}<bdi dir="ltr" class="num font-semibold">{{ number_format($s['values'][$k], 2) }}</bdi>@endforeach</span></div>@endforeach</div>
    <div class="chart-axis num">@foreach ($chart['keys'] as $k => $key)<span>{{ $k % $step === 0 ? $short($key) : '' }}</span>@endforeach</div>
</div>
<details class="mt-3"><summary class="cursor-pointer text-sm text-accent min-h-8">{{ __('الأرقام في جدول') }}</summary><div class="max-h-72 overflow-auto"><table class="table"><thead><tr><th>{{ __('التاريخ') }}</th>@foreach ($chart['series'] as $s)<th>{{ __($s['name']) }}</th>@endforeach</tr></thead><tbody>@foreach ($chart['keys'] as $k => $key)<tr><td><bdi dir="ltr" class="num">{{ $key }}</bdi></td>@foreach ($chart['series'] as $s)<td><bdi dir="ltr" class="num">{{ number_format($s['values'][$k], 2) }}</bdi></td>@endforeach</tr>@endforeach</tbody></table></div></details>@endif
</section>
