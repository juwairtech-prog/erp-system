@extends('layouts.app')
@section('title', __('لوحة المالك'))
@section('actions')<button type="button" class="btn-quiet print:hidden" onclick="window.print()">{{ __('طباعة') }}</button>@endsection
@section('content')
@if ($error)<p class="mb-5 rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-amber-900">{{ $error }} @can('rates.manage')<a class="link" href="{{ route('rates.index') }}">{{ __('أسعار الصرف') }}</a>@endcan</p>@endif
@if ($o)
@php($m = fn ($v) => number_format($v, 2))
<p class="mb-4 text-muted">{{ $branch?->name ?? __('كل الفروع مجمعة') }}. {{ __('المبالغ بعملة :v1 حتى اليوم.', ['v1' => $code]) }}</p>
@unless ($o['recorded'])<p class="mb-5 rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-amber-900">{{ __('لم يُسجل رأس مال ولا أرصدة افتتاحية بعد، فالأرقام أدناه لا تكتمل إلا بتسجيلها.') }}</p>@endunless
@if ($o['unbalanced'])<p class="mb-5 rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-amber-900">{{ __('في المركز المالي فرق يحتاج إلى مراجعة المحاسب قبل الاعتماد على هذه القيمة.') }}</p>@endif
<dl class="mb-6 grid grid-cols-2 lg:grid-cols-4 gap-4">
@foreach ([['القيمة الدفترية اليوم', $o['book']], ['ما وضعه المالك', $o['put']], ['الأرباح منذ البداية', $o['earned']], ['المسحوبات', -$o['parts']['drawn']]] as [$label, $v])<x-stat :stat="['label' => $label, 'value' => $v, 'format' => 'money', 'change' => null, 'url' => null, 'bad' => $v < 0]" />@endforeach
</dl>
<div class="grid lg:grid-cols-2 gap-6 items-start mb-6">
<section class="card overflow-x-auto"><h2 class="px-4 pt-4 pb-2">{{ __('كيف وصلت الشركة إلى قيمتها') }}</h2><table class="table"><tbody>
@foreach ([['start', __('رأس المال في البداية').($o['since'] ? ' ('.$o['since'].')' : '')], ['opening', __('أرصدة افتتاحية أُدخلت عند بدء النظام')], ['added', __('إضافات المالك')], ['drawn', __('المسحوبات')], ['prior', __('أرباح السنوات السابقة')], ['profit', __('ربح هذه السنة حتى اليوم')], ['other', __('حركات أخرى في حقوق الملكية')], ['rounding', __('فروق ترجمة العملات والتقريب')]] as [$k, $label])@if (in_array($k, ['start', 'added', 'drawn', 'profit'], true) || abs($o['parts'][$k]) >= 0.01)<tr><td>{{ $label }}</td><td class="text-end"><bdi dir="ltr" class="num {{ $o['parts'][$k] < 0 ? 'text-red-700' : '' }}">{{ $m($o['parts'][$k]) }}</bdi></td></tr>@endif @endforeach
</tbody><tfoot><tr class="font-bold bg-canvas"><td>{{ __('القيمة الدفترية اليوم') }}</td><td class="text-end"><bdi dir="ltr" class="num">{{ $m($o['book']) }}</bdi></td></tr></tfoot></table></section>
<section class="card overflow-x-auto"><h2 class="px-4 pt-4 pb-2">{{ __('أين مال الشركة الآن') }}</h2><table class="table"><tbody>
@foreach ($o['wealth'] as $label => $v)<tr><td>{{ __($label) }}</td><td class="text-end"><bdi dir="ltr" class="num">{{ $m($v) }}</bdi></td></tr>@endforeach
<tr><td>{{ __('يُخصم: ما على الشركة لغيرها') }}</td><td class="text-end"><bdi dir="ltr" class="num text-red-700">{{ $m(-$o['owed']) }}</bdi></td></tr>
</tbody><tfoot><tr class="font-bold bg-canvas"><td>{{ __('القيمة الدفترية اليوم') }}</td><td class="text-end"><bdi dir="ltr" class="num">{{ $m($o['book']) }}</bdi></td></tr></tfoot></table></section>
</div>
<p class="mb-6 max-w-3xl text-muted">{{ __('القيمة الدفترية هي ما تملكه الشركة ناقصًا ما عليها حسب السجلات، والمخزون فيها بالتكلفة. وهي غير سعر بيع الشركة، الذي يعتمد أيضًا على السمعة والأرباح المتوقعة.') }}</p>
<div class="space-y-6"><x-columns :chart="$o['months']" />@if ($o['branches'])<x-ranking title="ربح كل فرع هذه السنة" :rows="$o['branches']" />@endif</div>
@endif
@can('journal.post')
<form method="post" action="{{ route('dashboards.owner.move') }}" class="card p-6 mt-6 max-w-3xl print:hidden">@csrf <h2 class="mb-1">{{ __('تسجيل حركة للمالك') }}</h2><p class="mb-5 text-muted">{{ __('يُسجل القيد مباشرة. لتصحيح خطأ اعكس القيد من شاشة القيود اليومية.') }}</p>
    <div class="grid sm:grid-cols-2 gap-5"><x-select name="kind" label="الحركة" :options="array_map(fn ($x) => $x[0], App\Modules\Reports\Http\Controllers\DashboardController::MOVES)" /><x-select name="branch_id" label="الفرع" :options="$branches->mapWithKeys(fn ($b) => [$b->id => $b->name.' ('.$b->currency_code.')'])" :value="$branch?->id" /><x-input name="amount" label="المبلغ بعملة الفرع" required inputmode="decimal" dir="ltr" /><x-select name="account_id" label="الصندوق أو البنك" :options="$accounts->pluck('name', 'id')" /><x-input name="date" label="التاريخ" type="date" :value="now()->format('Y-m-d')" required /><x-input name="notes" label="ملاحظات" maxlength="150" /></div>
    <button class="btn mt-5">{{ __('تسجيل') }}</button></form>
@endcan
@endsection
