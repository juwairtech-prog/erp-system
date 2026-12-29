@extends('layouts.app')
@section('title', __('تسليم طلب البيع ').$order->number)
@section('content')
<form method="post" action="{{ route('deliveries.store') }}">
    @csrf <input type="hidden" name="order_id" value="{{ $order->id }}">
    <p class="mb-4">{{ __('العميل:') }} <strong>{{ __($order->customer->name) }}</strong></p>
    <div class="card p-6 mb-5 grid sm:grid-cols-2 gap-5">
        <x-select name="warehouse_id" label="المستودع" :options="$warehouses->mapWithKeys(fn ($w) => [$w->id => __($w->name)])" />
        <x-input name="date" label="التاريخ" type="date" :value="now()->format('Y-m-d')" required />
        <x-input name="notes" label="ملاحظات" />
    </div>
    <div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرمز') }}</th><th>{{ __('الصنف') }}</th><th>{{ __('المتبقي') }}</th><th>{{ __('المسلّم الآن') }}</th></tr></thead><tbody>
    @foreach ($order->lines as $l)@php($left = round($l->quantity - $l->delivered_quantity, 3))@if ($left > 0)
        <tr><td><bdi>{{ $l->item->code }}</bdi></td><td>{{ $l->item->name }}</td><td class="whitespace-nowrap"><span class="num">@qty($left)</span> {{ __($l->item->unit->name) }}</td><td><input class="field num w-28!" name="quantity[{{ $l->id }}]" value="{{ old('quantity.'.$l->id, $left) }}" inputmode="decimal" dir="ltr" aria-label="{{ $l->item->code }}"></td></tr>@endif @endforeach
    </tbody></table></div>
    <div class="mt-5 flex gap-3"><button class="btn">{{ __('تسجيل التسليم') }}</button><a class="btn-quiet" href="{{ route('sales-orders.show', $order) }}">{{ __('إلغاء') }}</a></div>
</form>
@endsection
