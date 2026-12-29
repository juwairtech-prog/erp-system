<form class="mb-5 flex flex-wrap items-end gap-4 print:hidden">
    @if ($period ?? true)<div><label class="mb-1.5 block font-semibold" for="from">{{ __('من تاريخ') }}</label><input class="field" type="date" id="from" name="from" value="{{ $from }}"></div>@endif
    <div><label class="mb-1.5 block font-semibold" for="to">{{ ($period ?? true) ? __('إلى تاريخ') : __('في تاريخ') }}</label><input class="field" type="date" id="to" name="to" value="{{ $to }}"></div>
    @if ($codes ?? [])<div><label class="mb-1.5 block font-semibold" for="view">{{ __('العرض') }}</label><select class="field" id="view" name="view"><option value="all">{{ __('كل الفروع مجمعة') }}</option>@foreach ($codes as $c)<option value="{{ $c }}" @selected($view === $c)>{{ __('فروع ').$c.__(' فقط') }}</option>@endforeach</select></div>@endif
    <button class="btn">{{ __('عرض') }}</button><button type="button" class="btn-quiet" onclick="window.print()">{{ __('طباعة') }}</button>
</form>
