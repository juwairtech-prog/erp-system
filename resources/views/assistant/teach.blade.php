@extends('layouts.app')
@section('title', __('قوالب ومهارات المساعد'))
@section('content')
<div class="grid lg:grid-cols-2 gap-6 items-start">
<section class="space-y-4"><div><h2>{{ __('مهارات الشركة') }}</h2><p class="text-muted">{{ __('علّم المساعد ما يخص شركتك: سياسة، أو خطوات، أو جواب متكرر. ما تكتبه هنا يراه كل من يسأل، فلا تضع فيه سرًا.') }}</p></div>
    @if ($skills->isNotEmpty())<ul class="card divide-y divide-line">@foreach ($skills as $s)<li class="px-4 py-3 flex justify-between gap-4"><a class="link" href="{{ route('skills.edit', $s) }}">{{ $s->name }}</a><x-status :active="$s->is_active" /></li>@endforeach</ul>@endif
    <form method="post" action="{{ route('skills.store') }}" class="card p-6 space-y-5">@csrf<h2>{{ __('إضافة مهارة') }}</h2>@include('assistant.skill-fields', ['skill' => null])<button class="btn">{{ __('إضافة المهارة') }}</button></form>
</section>
<section class="space-y-4"><div><h2>{{ __('قوالب الخطابات') }}</h2><p class="text-muted">{{ __('النص الذي يظهر جاهزًا في طلبات الموظفين وخطابات الشركة.') }}</p></div>
    <ul class="card divide-y divide-line">@foreach ($templates as $t)<li class="px-4 py-3 flex flex-wrap justify-between gap-x-4"><span><a class="link" href="{{ route('templates.edit', $t) }}">{{ __($t->name) }}</a> @if ($t->name !== App\Modules\Office\Models\LetterTemplate::TYPES[$t->type])<span class="text-sm text-muted">{{ __(App\Modules\Office\Models\LetterTemplate::TYPES[$t->type]) }}</span>@endif</span><x-status :active="$t->is_active" /></li>@endforeach</ul>
    <details class="card"><summary class="p-4 font-semibold cursor-pointer text-accent">{{ __('إضافة قالب') }}</summary><form method="post" action="{{ route('templates.store') }}" class="px-6 pb-6 space-y-5">@csrf @include('assistant.template-fields', ['template' => null, 'words' => App\Modules\Office\Services\LetterText::WORDS])<button class="btn">{{ __('إضافة القالب') }}</button></form></details>
</section>
</div>
@endsection
