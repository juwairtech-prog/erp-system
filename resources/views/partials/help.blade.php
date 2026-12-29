<dialog id="help" class="sheet-dialog print:hidden" aria-labelledby="help-title" data-wait="{{ __('لحظة…') }}" data-failed="{{ __('تعذر الرد الآن. حاول مرة أخرى.') }}">
    <div class="mb-3 flex items-start justify-between gap-3"><h2 id="help-title">{{ $help['title'] }}</h2><button type="button" class="btn-quiet shrink-0" data-close>{{ __('إغلاق') }}</button></div>
    <p class="mb-4 leading-relaxed">{{ $help['about'] }}</p>
    @if ($help['can'])<h3 class="mb-2 font-bold text-ink">{{ __('ما تستطيعه هنا') }}</h3><ul class="mb-4 list-disc ps-5 space-y-2 leading-relaxed">@foreach ($help['can'] as $line)<li>{{ $line }}</li>@endforeach</ul>@endif
    @if ($help['cannot'])<div class="mb-4 rounded-md bg-canvas px-4 py-3"><h3 class="mb-1 font-bold text-ink">{{ __('خارج صلاحيتك') }}</h3><p class="mb-1 text-sm text-muted">{{ __('إن كان من عملك فاطلب الصلاحية من مدير النظام باسمها:') }}</p><ul class="list-disc ps-5">@foreach ($help['cannot'] as $line)<li>{{ $line }}</li>@endforeach</ul></div>@endif
    <form action="{{ route('assistant.ask') }}" class="border-t border-line pt-4" data-download><label class="mb-1.5 block font-semibold" for="help-q">{{ __('لم تجد ما تريد؟ اسأل المساعد') }}</label><div class="flex gap-2"><input class="field" id="help-q" name="q" maxlength="1000" required autocomplete="off"><button class="btn-quiet shrink-0">{{ __('اسأل') }}</button></div><p class="mt-1.5 text-sm text-muted">{{ __('لا يُحفظ سؤالك.') }}</p></form>
    <div data-answer class="mt-3 whitespace-pre-line rounded-md bg-canvas px-4 py-3 leading-relaxed" role="status" hidden></div>
</dialog>
