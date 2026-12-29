@extends('layouts.app')
@section('title', __('ورقة جرد'))
@section('actions')<button type="button" class="btn print:hidden" onclick="window.print()">{{ __('طباعة') }}</button>@endsection
@section('content')
<p class="mb-4">{{ $doc->branch->name }} - {{ __($doc->warehouse->name) }}، <bdi dir="ltr" class="num">{{ $doc->date->format('Y-m-d') }}</bdi>{{ __('. الكميات الدفترية مخفية حتى يكون العد مستقلًا.') }}</p>
<div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرمز') }}</th><th>{{ __('الصنف') }}</th><th>{{ __('الوحدة') }}</th><th>{{ __('الكمية الفعلية') }}</th></tr></thead><tbody>
@foreach ($lines as $l)<tr><td><bdi>{{ $l->item->code }}</bdi></td><td>{{ $l->item->name }}</td><td>{{ __($l->item->unit->name) }}</td><td class="w-40 border-s border-line"></td></tr>@endforeach
</tbody></table></div>
<p class="mt-8 flex gap-16"><span>{{ __('القائم بالعد: ..............................') }}</span><span>{{ __('المراجع: ..............................') }}</span></p>
@endsection
