<x-select name="type" label="يستخدم في" :options="App\Modules\Office\Models\LetterTemplate::TYPES" :value="$template?->type" />
<x-input name="name" label="اسم القالب" :value="$template?->name" required />
<x-area name="body" label="النص" :value="$template?->body" required rows="12" />
<div><p class="font-semibold mb-2">{{ __('كلمات تُملأ تلقائيًا') }}</p><p class="mb-2 text-sm text-muted">{{ __('اضغط الكلمة لإضافتها في موضع الكتابة.') }}</p><div class="flex flex-wrap gap-2">@foreach ($words as $k => $label)<button type="button" class="rounded-md border border-line bg-surface px-3 py-1.5 cursor-pointer hover:bg-canvas" data-word="{{ '{'.$k.'}' }}">{{ __($label) }}</button>@endforeach</div></div>
<script>document.querySelectorAll('[data-word]').forEach(b => b.addEventListener('click', () => { const t = b.closest('form').querySelector('textarea[name=body]'); t.setRangeText(b.dataset.word, t.selectionStart, t.selectionEnd, 'end'); t.focus(); }));</script>
