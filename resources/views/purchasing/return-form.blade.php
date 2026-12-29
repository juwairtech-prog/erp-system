@extends('layouts.app')
@section('title', __('مرتجع من الفاتورة ').$invoice->number)
@section('content')
<form method="post" action="{{ route('purchase-returns.store') }}" onsubmit="return confirm({{ Js::from(__('ستخرج الكميات من المخزون ويُخصم مبلغها من حساب المورد. هل تتابع؟')) }})">
    @csrf <input type="hidden" name="invoice_id" value="{{ $invoice->id }}">
    <p class="mb-4">{{ __('المورد:') }} <strong>{{ $invoice->supplier->name }}</strong></p>
    <div class="card p-6 mb-5 grid sm:grid-cols-2 gap-5"><x-input name="date" label="التاريخ" type="date" :value="now()->format('Y-m-d')" required /><x-input name="notes" label="سبب الإرجاع" /></div>
    <div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرمز') }}</th><th>{{ __('الصنف') }}</th><th>{{ __('المتاح للإرجاع') }}</th><th>{{ __('الكمية المرتجعة') }}</th></tr></thead><tbody>
    @foreach ($invoice->lines as $l)@php($left = round($l->quantity - $l->returned_quantity, 3))@if ($left > 0)
        <tr><td><bdi>{{ $l->item->code }}</bdi></td><td>{{ $l->item->name }}</td><td class="whitespace-nowrap"><span class="num">@qty($left)</span> {{ __($l->item->unit->name) }}</td><td><input class="field num w-28!" name="quantity[{{ $l->id }}]" value="{{ old('quantity.'.$l->id) }}" inputmode="decimal" dir="ltr" aria-label="{{ $l->item->code }}"></td></tr>@endif @endforeach
    </tbody></table></div>
    <div class="mt-5 flex gap-3"><button class="btn">{{ __('ترحيل المرتجع') }}</button><a class="btn-quiet" href="{{ route('purchase-invoices.show', $invoice) }}">{{ __('إلغاء') }}</a></div>
</form>
@endsection
