<fieldset class="card p-6" data-rows="{{ $group }}">
    <legend class="sr-only">{{ __($title) }}</legend>
    <h2 class="mb-3">{{ __($title) }}</h2>
    <div class="space-y-3" data-list>
        @foreach (array_values($rows) as $i => $row)
            <div class="flex flex-wrap items-end gap-3" data-row>
                @foreach ($columns as $key => $label)<label class="grow basis-32"><span class="text-sm text-muted">{{ __($label) }}</span><input class="field" name="{{ $group }}[{{ $i }}][{{ $key }}]" value="{{ $row[$key] ?? '' }}"></label>@endforeach
                <button type="button" class="min-h-11 px-2 text-red-700 cursor-pointer" data-remove>{{ __('حذف') }}</button>
            </div>
        @endforeach
    </div>
    <template><div class="flex flex-wrap items-end gap-3" data-row>
        @foreach ($columns as $key => $label)<label class="grow basis-32"><span class="text-sm text-muted">{{ __($label) }}</span><input class="field" data-n="{{ $key }}"></label>@endforeach
        <button type="button" class="min-h-11 px-2 text-red-700 cursor-pointer" data-remove>{{ __('حذف') }}</button>
    </div></template>
    <button type="button" class="btn-quiet mt-3" data-add>{{ __('إضافة') }}</button>
</fieldset>
