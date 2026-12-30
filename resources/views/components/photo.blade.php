{{-- صورة الموظف كاملة. مع action يمكن تغييرها، ويختار المستخدم موضع القص قبل الرفع --}}
@props(['employee', 'action' => null, 'removable' => false])
<div {{ $attributes }}>
    <div class="aspect-3/4 overflow-hidden rounded-lg border border-line bg-slate-200 grid place-items-center">@if ($employee->photo_id)<img src="{{ $employee->photoUrl() }}" alt="{{ __('صورة :v1', ['v1' => $employee->name]) }}" class="size-full object-cover">@else<span class="text-4xl font-bold text-heading/50" aria-hidden="true">{{ mb_substr($employee->name, 0, 1) }}</span>@endif</div>
    @if ($action)
    <form method="post" action="{{ $action }}" enctype="multipart/form-data" id="photo-form" class="mt-2">@csrf
        <label class="btn-quiet w-full px-2! text-center focus-within:border-brand">{{ $employee->photo_id ? __('تغيير الصورة') : __('إضافة صورة') }}<input type="file" name="photo" accept="image/*" class="sr-only"></label>
        <p id="photo-error" role="alert" class="mt-1.5 text-sm text-red-700" hidden>{{ __('تعذرت قراءة الصورة. اختر صورة JPG أو PNG.') }}</p>
        <noscript><button class="btn mt-2">{{ __('حفظ الصورة') }}</button></noscript>
    </form>
    @if ($removable && $employee->photo_id)<form method="post" action="{{ $action }}" onsubmit="return confirm(@js(__('هل تزيل الصورة؟')))">@csrf @method('delete')<button class="mt-1 min-h-11 w-full cursor-pointer text-sm text-red-700 underline underline-offset-4">{{ __('إزالة الصورة') }}</button></form>@endif
    <dialog id="photo-dialog" class="m-auto w-[min(22rem,calc(100vw-2rem))] rounded-lg border border-line p-5 backdrop:bg-black/60" aria-labelledby="photo-title">
        <h2 id="photo-title" class="mb-1">{{ __('موضع الصورة') }}</h2><p class="mb-3 text-sm text-muted">{{ __('اسحب الصورة ليكون الوجه في الوسط.') }}</p>
        <canvas width="600" height="800" class="mx-auto block w-60 aspect-3/4 cursor-move touch-none rounded-md border border-line bg-surface"></canvas>
        <label class="mt-3 flex items-center gap-3"><span class="font-semibold">{{ __('التكبير') }}</span><input type="range" min="1" max="4" step="0.01" value="1" class="grow accent-brand"></label>
        <div class="mt-4 flex gap-3"><button type="button" class="btn grow" data-save>{{ __('حفظ الصورة') }}</button><button type="button" class="btn-quiet" data-cancel>{{ __('إلغاء') }}</button></div>
    </dialog>
    <script src="/js/photo.js?v={{ filemtime(public_path('js/photo.js')) }}" defer></script>
    @endif
</div>
