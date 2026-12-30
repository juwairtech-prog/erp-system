@extends('layouts.app')
@section('title', $item->code.' - '.$item->name)
@section('actions')@can('items.manage')<a class="btn-quiet" href="{{ route('items.edit', $item) }}">{{ __('تعديل') }}</a>@endcan @endsection
@section('content')
@if ($item->photo_id)<a href="{{ $item->photoUrl() }}" target="_blank" class="mb-6 inline-block"><x-item-photo :item="$item" class="max-h-56 max-w-full" /></a>@endif
<dl class="mb-6 grid grid-cols-2 md:grid-cols-4 gap-x-6 gap-y-3">
    <div><dt class="text-sm text-muted">{{ __('الوحدة') }}</dt><dd class="font-semibold">{{ __($item->unit->name) }}</dd></div>
    @if ($item->brand)<div><dt class="text-sm text-muted">{{ __('العلامة') }}</dt><dd class="font-semibold">{{ $item->brand }}</dd></div>@endif
    @if ($item->category)<div><dt class="text-sm text-muted">{{ __('التصنيف') }}</dt><dd class="font-semibold">{{ $item->category->name }}</dd></div>@endif
    @if ($item->barcode)<div><dt class="text-sm text-muted">{{ __('الباركود') }}</dt><dd class="font-semibold"><bdi>{{ $item->barcode }}</bdi></dd></div>@endif
    @if ($item->reorder_level > 0)<div><dt class="text-sm text-muted">{{ __('حد الطلب') }}</dt><dd class="font-semibold num">@qty($item->reorder_level)</dd></div>@endif
    <div><dt class="text-sm text-muted">{{ __('الحالة') }}</dt><dd><x-status :active="$item->is_active" /></dd></div>
    @foreach ($item->itemAttributes as $a)<div><dt class="text-sm text-muted">{{ $a->name }}</dt><dd class="font-semibold">{{ $a->value }}</dd></div>@endforeach
    @if ($item->notes)<div class="col-span-2 md:col-span-4"><dt class="text-sm text-muted">{{ __('ملاحظات') }}</dt><dd>{{ $item->notes }}</dd></div>@endif
</dl>
<div class="grid lg:grid-cols-2 gap-6 mb-6 items-start">
    <section class="card overflow-x-auto"><h2 class="px-4 pt-4 pb-2">{{ __('الرصيد في المستودعات') }}</h2><table class="table">
        <thead><tr><th>{{ __('الفرع') }}</th><th>{{ __('المستودع') }}</th><th>{{ __('الكمية') }}</th>@can('inventory.cost')<th>{{ __('متوسط التكلفة') }}</th>@endcan</tr></thead><tbody>
        @forelse ($balances as $b)
            <tr><td>{{ $b->warehouse->branch->name }}</td><td>{{ __($b->warehouse->name) }}</td><td class="num font-semibold">@qty($b->quantity)</td>@can('inventory.cost')<td class="num whitespace-nowrap">@money($b->value / $b->quantity) {{ $b->warehouse->branch->currency_code }}</td>@endcan</tr>
        @empty
            <tr><td colspan="4" class="text-muted">{{ __('لا يوجد رصيد.') }}</td></tr>
        @endforelse
    </tbody></table></section>
    @if ($prices->isNotEmpty())
    <section class="card overflow-x-auto"><h2 class="px-4 pt-4 pb-2">{{ __('أسعار البيع قبل الضريبة') }}</h2><table class="table"><thead><tr><th>{{ __('الفرع') }}</th><th>{{ __('تجزئة') }}</th><th>{{ __('جملة') }}</th></tr></thead><tbody>
        @foreach ($branches as $b)@if ($p = $prices->get($b->id))<tr><td>{{ $b->name }}</td><td class="num whitespace-nowrap">{{ $p->retail === null ? '' : (float) $p->retail.' '.$b->currency_code }}</td><td class="num whitespace-nowrap">{{ $p->wholesale === null ? '' : (float) $p->wholesale.' '.$b->currency_code }}</td></tr>@endif @endforeach
    </tbody></table></section>
    @endif
    @if ($alternatives->isNotEmpty())
    <section class="card overflow-x-auto"><h2 class="px-4 pt-4 pb-2">{{ __('البدائل') }}</h2><table class="table"><tbody>
        @foreach ($alternatives as $a)<tr><td><a class="link" href="{{ route('items.show', $a) }}"><bdi>{{ $a->code }}</bdi></a></td><td>{{ $a->name }}</td><td class="num font-semibold">@qty($a->stock)</td></tr>@endforeach
    </tbody></table></section>
    @endif
    @if ($item->numbers->isNotEmpty())
    <section class="card p-4"><h2 class="mb-2">{{ __('أرقام القطعة') }}</h2><ul class="space-y-1">@foreach ($item->numbers as $n)<li><bdi class="font-semibold">{{ $n->number }}</bdi> <span class="text-muted">{{ $n->brand }}</span></li>@endforeach</ul></section>
    @endif
    @if ($item->vehicles->isNotEmpty())
    <section class="card p-4"><h2 class="mb-2">{{ __('السيارات المتوافقة') }}</h2><ul class="space-y-1">@foreach ($item->vehicles as $v)<li>{{ $v->make }} {{ $v->model }} @if ($v->year_from || $v->year_to)<bdi dir="ltr" class="num text-muted">{{ $v->year_from }}–{{ $v->year_to }}</bdi>@endif</li>@endforeach</ul></section>
    @endif
</div>
<section class="card overflow-x-auto"><h2 class="px-4 pt-4 pb-2">{{ __('حركة الصنف') }}</h2><table class="table">
    <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('الحركة') }}</th><th>{{ __('المستند') }}</th><th>{{ __('المستودع') }}</th><th>{{ __('الكمية') }}</th>@can('inventory.cost')<th>{{ __('القيمة') }}</th>@endcan<th>{{ __('الرصيد بعدها') }}</th></tr></thead><tbody>
    @forelse ($movements as $m)
        <tr><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ $m->date->format('Y-m-d') }}</bdi></td><td>{{ __(App\Modules\Inventory\Models\StockMovement::TYPES[$m->type] ?? $m->type) }}</td><td class="whitespace-nowrap"><bdi dir="ltr" class="num">{{ $m->document_number }}</bdi></td><td>{{ __($m->warehouse->name) }}</td>
        <td class="num font-semibold {{ $m->quantity < 0 ? 'text-red-700' : 'text-teal-800' }}"><bdi dir="ltr">@qty($m->quantity)</bdi></td>@can('inventory.cost')<td class="num"><bdi dir="ltr">@money($m->value)</bdi></td>@endcan<td class="num">@qty($m->balance_quantity)</td></tr>
    @empty
        <tr><td colspan="7" class="text-muted">{{ __('لا توجد حركة على هذا الصنف.') }}</td></tr>
    @endforelse
</tbody></table></section>
{{ $movements->links() }}
@endsection
