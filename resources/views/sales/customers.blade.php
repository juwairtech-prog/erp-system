@extends('layouts.app')
@section('title', __('العملاء'))
@section('actions')@can('customers.manage')<a class="btn" href="{{ route('customers.create') }}">{{ __('إضافة عميل') }}</a>@endcan @endsection
@section('content')
@if ($loose->isNotEmpty())<p class="mb-5 rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-amber-900">{{ __('على حساب العملاء قيود قديمة بلا اسم عميل، وصافيها') }} @foreach ($loose as $r)<bdi class="num">@money($r->balance) {{ $r->currency_code }}</bdi> @endforeach{{ __('. اعكسها وسجلها باسم العميل.') }}</p>@endif
<form class="mb-5 flex gap-3 max-w-lg"><label class="sr-only" for="q">{{ __('بحث') }}</label><input class="field" id="q" name="q" type="search" value="{{ request('q') }}" placeholder="{{ __('الاسم أو الهاتف أو الرقم الضريبي') }}"><button class="btn-quiet">{{ __('بحث') }}</button></form>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('العميل') }}</th><th>{{ __('الهاتف') }}</th><th>{{ __('الرقم الضريبي') }}</th><th>{{ __('الرصيد') }}</th><th>{{ __('الحالة') }}</th></tr></thead><tbody>
@forelse ($customers as $d)
    <tr><td class="font-semibold"><a class="link" href="{{ route('customers.show', $d) }}">{{ __($d->name) }}</a></td><td><bdi dir="ltr">{{ $d->phone }}</bdi></td><td class="num">{{ $d->tax_number }}</td><td>@foreach ($balances[$d->id] ?? [] as $b)@if (abs($b->balance) >= 0.005)<bdi dir="ltr" class="block num {{ $b->balance < 0 ? 'text-red-700' : '' }}">@money($b->balance) {{ $b->currency_code }}</bdi>@endif @endforeach</td><td><x-status :active="$d->is_active" /></td></tr>
@empty
    <tr><td colspan="5" class="text-muted">{{ __('لا يوجد عميل مطابق.') }}</td></tr>
@endforelse
</tbody></table></div>
{{ $customers->links() }}
@endsection
