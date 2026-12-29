@extends('layouts.app')
@section('title', $letter->exists ? __('تعديل الخطاب ').$letter->number : __('خطاب جديد'))
@section('content')
<form method="post" action="{{ $letter->exists ? route('letters.update', $letter) : route('letters.store') }}" class="card p-6 max-w-3xl space-y-5" id="letter">
    @csrf @if ($letter->exists) @method('put') @endif
    <div class="grid sm:grid-cols-2 gap-5">
        <x-select name="template" label="القالب" :required="false" :options="['' => __('بلا قالب')] + $templates->pluck('name', 'id')->all()" />
        <x-select name="person" label="عن الموظف" :required="false" :options="['' => __('لا أحد')] + $people->pluck('name', 'id')->all()" hint="يملأ بياناته في القالب." />
        <x-input name="recipient" label="موجه إلى" :value="$letter->recipient" required placeholder="{{ __('السادة / ... المحترمين') }}" />
        <x-input name="date" label="التاريخ" type="date" :value="$letter->date?->format('Y-m-d')" required />
    </div>
    <x-input name="subject" label="الموضوع" :value="$letter->subject" required />
    <x-area name="body" label="نص الخطاب" :value="$letter->body" required rows="14" />
    @include('assistant.improve')
    <x-input name="signatory" label="اسم الموقّع وصفته" :value="$letter->signatory" />
    <div class="flex gap-3"><button class="btn">{{ __('حفظ الخطاب') }}</button><a class="btn-quiet" href="{{ $letter->exists ? route('letters.show', $letter) : route('letters.index') }}">{{ __('إلغاء') }}</a></div>
</form>
<script>
    const f = document.getElementById('letter'), T = {{ Js::from($templates->keyBy('id')) }}, P = {{ Js::from($people->keyBy('id')) }}, W = {{ Js::from($words) }};
    const apply = () => {
        const t = T[f.elements.template.value]; if (!t) return;
        if (f.elements.body.value.trim() && f.elements.body.value !== f.dataset.auto && !confirm({{ Js::from(__('يستبدل القالب النص الحالي. هل تتابع؟')) }})) return;
        const w = { ...W, ...(P[f.elements.person.value]?.words || {}), purpose: f.elements.recipient.value };
        f.elements.body.value = f.dataset.auto = t.body.replace(/\{([a-z_]+)\}/g, (m, k) => w[k] || '........');
        if (!f.elements.subject.value) f.elements.subject.value = t.name;
    };
    f.elements.template.addEventListener('change', apply); f.elements.person.addEventListener('change', apply);
</script>
@endsection
