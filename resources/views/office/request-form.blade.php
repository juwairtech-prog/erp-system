@extends('layouts.app')
@section('title', __(App\Modules\Office\Models\EmployeeRequest::TYPES[$type]))
@section('content')
<form method="post" action="{{ route('requests.store', $type) }}" class="card p-6 max-w-3xl space-y-5" id="letter">
    @csrf
    <div class="grid sm:grid-cols-2 gap-5">
    @if ($type === 'leave')
        <div class="sm:col-span-2"><x-select name="leave_type" label="نوع الإجازة" :options="App\Modules\HR\Models\Leave::TYPES" /></div>
        <x-input name="from_date" label="من تاريخ" type="date" :value="request('from_date')" required /><x-input name="to_date" label="إلى تاريخ" type="date" :value="request('to_date')" required />
        <p class="sm:col-span-2 text-muted">{{ __('رصيدك من الإجازة السنوية:') }} <strong class="num">{{ $e->leaveBalance() }}</strong> {{ __('يوم') }}</p>
    @elseif ($type === 'advance')
        <x-input name="amount" label="المبلغ" :value="request('amount')" required inputmode="decimal" dir="ltr" /><x-input name="monthly" label="القسط الشهري" required inputmode="decimal" dir="ltr" hint="يُخصم من راتبك كل شهر حتى تنتهي." />
    @elseif ($type === 'raise')
        <x-input name="amount" label="الزيادة الشهرية المطلوبة" :value="request('amount')" required inputmode="decimal" dir="ltr" />
    @elseif ($type === 'resignation')
        <x-input name="last_day" label="آخر يوم عمل" type="date" :value="request('last_day')" required :min="now()->format('Y-m-d')" />
    @elseif ($type === 'certificate')
        <x-input name="purpose" label="الجهة المقدم إليها" required hint="مثال: البنك الأهلي، أو من يهمه الأمر." />
        @if ($templates->isNotEmpty())<x-select name="template_id" label="نوع الخطاب" :options="$templates->pluck('name', 'id')" />@endif
    @elseif ($type === 'bank')
        <x-input name="bank_name" label="البنك" :value="$e->bank_name" required /><x-input name="bank_account" label="رقم الحساب أو الآيبان" :value="$e->bank_account" required dir="ltr" />
    @else
        <div class="sm:col-span-2"><x-input name="subject" label="الموضوع" required /></div>
    @endif
    </div>
    @if ($type === 'certificate')<p class="text-muted">{{ __('تصدره الموارد البشرية على ورق الشركة، وتنزّله من هنا بعد الموافقة.') }}</p>
    @elseif ($type === 'bank')<p class="text-muted">{{ __('يبقى حسابك الحالي كما هو حتى توافق الموارد البشرية.') }}</p>
    @else
        @if ($templates->count() > 1)<x-select name="template" label="القالب" :options="$templates->pluck('name', 'id')" />@endif
        <x-area name="body" label="نص الطلب" required rows="10" hint="يتغير مع البيانات أعلاه حتى تعدله بنفسك." />
        @include('assistant.improve')
    @endif
    <div class="flex flex-wrap gap-3"><button class="btn">{{ __('إرسال الطلب') }}</button><a class="btn-quiet" href="{{ route('requests.index') }}">{{ __('إلغاء') }}</a></div>
</form>
@unless (in_array($type, ['certificate', 'bank'], true))
<script>
    // يملأ القالب بالبيانات المكتوبة، ويتوقف متى عدّل الموظف النص
    const form = document.getElementById('letter'), body = form.elements.body, templates = {{ Js::from($templates->pluck('body', 'id')) }}, words = {{ Js::from($words) }};
    const types = {{ Js::from(App\Modules\HR\Models\Leave::TYPES) }};
    let touched = body.value.trim() !== '';
    const digits = (v) => v.replace(/[٠-٩]/g, d => '٠١٢٣٤٥٦٧٨٩'.indexOf(d)).replace(/٫/g, '.').replace(/[,٬]/g, '');
    const fill = () => {
        if (touched) return;
        const v = (n) => form.elements[n]?.value || '', w = { ...words }, money = (n) => v(n) && !isNaN(v(n)) ? (+v(n)).toLocaleString('en', { minimumFractionDigits: 2 }) : '';
        Object.assign(w, { leave_type: types[v('leave_type')], from: v('from_date'), to: v('to_date'), last_day: v('last_day'), amount: money('amount'), monthly: money('monthly') });
        if (v('from_date') && v('to_date') && v('to_date') >= v('from_date')) w.days = Math.round((new Date(v('to_date')) - new Date(v('from_date'))) / 864e5) + 1;
        body.value = (templates[v('template')] ?? Object.values(templates)[0] ?? '').replace(/\{([a-z_]+)\}/g, (m, k) => w[k] || '........');
    };
    form.querySelectorAll('[inputmode=decimal]').forEach(i => i.addEventListener('input', () => { const c = digits(i.value); if (c !== i.value) i.value = c; }));
    form.addEventListener('input', (e) => { if (e.target === body) touched = body.value.trim() !== ''; else fill(); });
    form.addEventListener('change', (e) => { if (e.target !== body) fill(); });
    fill();
</script>
@endunless
@endsection
