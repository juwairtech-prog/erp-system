@extends('layouts.app')
@section('title', __('تحويل مخزون'))
@section('content')
<form method="post" action="{{ route('transfers.store') }}">
    @csrf
    <div class="card p-6 mb-5 grid sm:grid-cols-2 gap-5">
        <x-select name="warehouse_id" label="من مستودع" :options="$from->mapWithKeys(fn ($w) => [$w->id => $w->branch->name.' - '.__($w->name)])" />
        <x-select name="to_warehouse_id" label="إلى مستودع" :options="$to->mapWithKeys(fn ($w) => [$w->id => $w->branch->name.' - '.__($w->name)])" hint="بين فرعين تبقى البضاعة بالطريق حتى يستلمها الفرع الآخر." />
        <x-input name="date" label="التاريخ" type="date" :value="now()->format('Y-m-d')" required />
        <x-input name="notes" label="ملاحظات" />
    </div>
    @include('inventory.lines', ['cost' => false])
    <div class="mt-5 flex gap-3"><button class="btn">{{ __('إرسال التحويل') }}</button><a class="btn-quiet" href="{{ route('transfers.index') }}">{{ __('إلغاء') }}</a></div>
</form>
@endsection
