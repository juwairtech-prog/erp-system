@extends('layouts.app')
@section('title', __('الحضور - ').$branch->name)
@section('actions')<div class="flex flex-wrap gap-3"><a class="btn-quiet" href="{{ route('attendance.summary') }}">{{ __('ملخص الشهر') }}</a><a class="btn-quiet" href="{{ route('attendance.setup') }}">{{ __('الدوام وأجهزة البصمة') }}</a></div>@endsection
@section('content')
<form class="mb-5 flex flex-wrap items-end gap-4"><div><label class="mb-1.5 block font-semibold" for="date">{{ __('التاريخ') }}</label><input class="field" type="date" id="date" name="date" value="{{ $date }}" max="{{ now()->format('Y-m-d') }}" onchange="this.form.submit()"></div><button class="btn-quiet">{{ __('عرض') }}</button></form>
<p class="mb-4 text-muted">{{ __('الكل حاضر ما لم تسجل غير ذلك. اكتب الغياب والتأخير والعمل الإضافي فقط. الغياب بلا عذر يُخصم من الراتب، وبعذر لا يُخصم.') }}</p>
@if ($locked)<p class="mb-5 rounded-md border border-amber-300 bg-amber-50 px-4 py-3 text-amber-900">{{ __('رواتب هذا الشهر مرحّلة، فلا يتغير حضوره.') }}</p>@endif
<form method="post" action="{{ route('attendance.store') }}">
    @csrf <input type="hidden" name="branch_id" value="{{ $branch->id }}"><input type="hidden" name="date" value="{{ $date }}">
    <div class="card overflow-x-auto"><table class="table"><thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('الموظف') }}</th><th>{{ __('غائب') }}</th><th>{{ __('بعذر') }}</th><th>{{ __('تأخير بالدقائق') }}</th><th>{{ __('ساعات إضافية') }}</th><th>{{ __('ملاحظة') }}</th></tr></thead><tbody>
    @forelse ($employees as $e)@php($r = $records->get($e->id))
    <tr><td class="num">{{ $e->number }}</td><td class="font-semibold">{{ $e->name }}@if ($leaves->has($e->id))<span class="block text-sm font-normal text-amber-800">{{ __('في إجازة') }} {{ __(App\Modules\HR\Models\Leave::TYPES[$leaves[$e->id]]) }}</span>@endif<input type="hidden" name="rows[{{ $e->id }}][absent]" value="0"></td>
    <td><input type="checkbox" class="check" name="rows[{{ $e->id }}][absent]" value="1" @checked(old("rows.$e->id.absent", $r?->absent)) aria-label="{{ __('غياب ').$e->name }}"></td>
    <td><input type="checkbox" class="check" name="rows[{{ $e->id }}][excused]" value="1" @checked(old("rows.$e->id.excused", $r?->excused)) aria-label="{{ __('غياب بعذر ').$e->name }}"></td>
    <td><input class="field num w-24!" name="rows[{{ $e->id }}][late_minutes]" value="{{ old("rows.$e->id.late_minutes", $r?->late_minutes ?: '') }}" inputmode="numeric" dir="ltr" aria-label="{{ __('تأخير ').$e->name }}"></td>
    <td><input class="field num w-24!" name="rows[{{ $e->id }}][overtime_hours]" value="{{ old("rows.$e->id.overtime_hours", (float) $r?->overtime_hours ?: '') }}" inputmode="decimal" dir="ltr" aria-label="{{ __('إضافي ').$e->name }}"></td>
    <td><input class="field min-w-40" name="rows[{{ $e->id }}][notes]" value="{{ old("rows.$e->id.notes", $r?->notes) }}" maxlength="255" aria-label="{{ __('ملاحظة ').$e->name }}"></td></tr>
    @empty
    <tr><td colspan="7" class="text-muted">{{ __('لا يوجد موظفون في هذا الفرع.') }}</td></tr>
    @endforelse
    </tbody></table></div>
    @if ($employees->isNotEmpty() && ! $locked)<button class="btn mt-5">{{ __('حفظ الحضور') }}</button>@endif
</form>
<script>document.querySelectorAll('td [inputmode]').forEach(i => i.addEventListener('input', () => i.value = i.value.replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/٫/g, '.')));</script>
@endsection
