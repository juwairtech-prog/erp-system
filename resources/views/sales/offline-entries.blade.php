@extends('layouts.app')
@section('title', __('ما سُجل دون اتصال'))
@section('actions')<a class="btn" href="{{ route('offline.app', app(App\Modules\Platform\Services\Tenancy::class)->company()->code) }}">{{ __('شاشة العمل دون اتصال') }}</a>@endsection
@section('content')
<nav class="mb-5 flex flex-wrap gap-3">@foreach (App\Modules\Sales\Models\OfflineEntry::STATUSES as $k => $label)<a class="{{ $status === $k ? 'btn' : 'btn-quiet' }}" href="{{ route('offline.index', ['status' => $k]) }}">{{ __($label) }}</a>@endforeach</nav>
<div class="space-y-4">
@forelse ($entries as $e)
<article class="card p-5"><header class="mb-2 flex flex-wrap items-baseline justify-between gap-x-4"><h2>{{ __(App\Modules\Sales\Models\OfflineEntry::TYPES[$e->type]) }} <bdi dir="ltr" class="num">{{ $e->reference }}</bdi></h2><span class="text-sm text-muted">{{ $e->user->name }}، {{ $e->branch->name }}، <bdi dir="ltr" class="num">{{ $e->made_at->format('Y-m-d H:i') }}</bdi></span></header>
    @if ($e->message)<p class="mb-3 {{ $status === 'review' ? 'font-semibold text-amber-800' : 'text-muted' }}">{{ $e->message }}</p>@endif
    @if ($e->type === 'sale')<ul class="mb-3">@foreach ($e->payload['lines'] as $l)<li>{{ $items[$l['item_id']] ?? $l['item_id'] }}: <bdi dir="ltr" class="num">{{ $l['quantity'] }} × {{ $l['unit_price'] }}@if ((float) ($l['discount_percent'] ?? 0)) (-{{ $l['discount_percent'] }}%)@endif</bdi></li>@endforeach</ul><p class="font-semibold">{{ __('المقبوض') }}: <bdi dir="ltr" class="num">{{ number_format($e->payload['total'], 2) }} {{ $e->branch->currency_code }}</bdi></p>
    @if ($e->status === 'done' && auth()->user()->can('sales.view'))<p class="mt-2"><a class="link" href="{{ route('sales-invoices.show', $e->document_id) }}">{{ __('فتح الفاتورة') }}</a></p>@endif
    @else<p>{{ $items[$e->payload['item_id']] ?? '' }}: <strong class="num">{{ (float) $e->payload['quantity'] }}</strong></p>@endif
    @if ($status === 'review' && $reviewer)<div class="mt-4 pt-4 border-t border-line flex flex-wrap items-end gap-4">
        <form method="post" action="{{ route('offline.apply', $e) }}">@csrf @if ($e->type === 'count')<input type="hidden" name="force" value="1">@endif<button class="btn">{{ $e->type === 'count' ? __('اعتماد كمية الجهاز') : __('إعادة المحاولة واعتمادها') }}</button></form>
        <form method="post" action="{{ route('offline.drop', $e) }}" class="flex flex-wrap items-end gap-2">@csrf<div><label class="mb-1 block text-sm" for="r{{ $e->id }}">{{ __('سبب الاستبعاد') }}</label><input class="field" id="r{{ $e->id }}" name="reason" required maxlength="255"></div><button class="btn-danger">{{ __('استبعاد') }}</button></form></div>@endif
</article>
@empty<p class="card p-6 text-muted">{{ $status === 'review' ? __('لا شيء ينتظر المراجعة.') : __('لا توجد عمليات.') }}</p>@endforelse
</div>
{{ $entries->links() }}
@endsection
