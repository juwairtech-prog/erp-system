@extends('layouts.app')
@section('title', __('مسيرات الرواتب'))
@section('content')
<form method="post" action="{{ route('payrolls.store') }}" class="card p-4 mb-6 flex flex-wrap items-end gap-4">@csrf
    <div><label class="mb-1.5 block font-semibold" for="month">{{ __('إعداد مسير شهر') }}</label><input class="field" type="month" id="month" name="month" value="{{ old('month', now()->format('Y-m')) }}" max="{{ now()->format('Y-m') }}" required></div><button class="btn">{{ __('إعداد المسير') }}</button>
    <p class="w-full text-muted">{{ __('يُحسب من رواتب موظفي الفرع وحضورهم وإجازاتهم وسلفهم. لا يُرحّل شيء قبل مراجعتك.') }}</p></form>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الشهر') }}</th><th>{{ __('الفرع') }}</th><th>{{ __('الموظفون') }}</th><th>{{ __('صافي الرواتب') }}</th><th>{{ __('الحالة') }}</th></tr></thead><tbody>
@forelse ($docs as $d)
<tr><td><a class="link num" href="{{ route('payrolls.show', $d) }}"><bdi dir="ltr">{{ $d->month->format('Y-m') }}</bdi></a></td><td>{{ $d->branch->name }}</td><td class="num">{{ $d->lines_count }}</td><td class="num whitespace-nowrap">@money($d->net) {{ $d->branch->currency_code }}</td><td class="font-semibold {{ ['paid' => 'text-teal-800', 'posted' => 'text-amber-800'][$d->status] ?? 'text-muted' }}">{{ __(App\Modules\HR\Models\Payroll::STATUSES[$d->status]) }}</td></tr>
@empty
<tr><td colspan="5" class="text-muted">{{ __('لا توجد مسيرات.') }}</td></tr>
@endforelse
</tbody></table></div>
{{ $docs->links() }}
@endsection
