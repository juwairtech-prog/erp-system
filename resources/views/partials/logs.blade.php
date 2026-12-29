@php($show = fn ($v) => is_array($v) ? (implode('، ', array_map(fn ($x) => __($labels['permissions'][$x] ?? $x), $v)) ?: __('لا شيء')) : (is_bool($v) ? ($v ? __('نعم') : __('لا')) : ($v ?? __('فارغ'))))
<table class="table">
    <thead><tr><th>{{ __('الوقت') }}</th><th>{{ __('المستخدم') }}</th><th>{{ __('العملية') }}</th><th>{{ __('الفرع') }}</th>@if ($details)<th>{{ __('التفاصيل') }}</th>@endif</tr></thead>
    <tbody>
    @forelse ($logs as $log)
        <tr>
            <td class="num whitespace-nowrap"><bdi dir="ltr">{{ $log->created_at->format('Y-m-d H:i') }}</bdi></td>
            <td>{{ $log->user?->name ?? __('النظام') }}</td>
            <td>{{ __($labels['actions'][$log->action] ?? $log->action) }} @if ($log->subject_type && ! in_array($log->action, ['login', 'logout'])){{ __($labels['subjects'][$log->subject_type] ?? $log->subject_type) }}: {{ __((string) $log->subject_label) }}@endif</td>
            <td>{{ $log->branch?->name ?? __('عام') }}</td>
            @if ($details)
                <td class="text-sm">
                    @if ($log->changes && $log->action !== 'created')
                        @foreach ($log->changes['new'] ?? [] as $key => $value)
                            <p><span class="text-muted">{{ __($labels['fields'][$key] ?? $key) }}:</span> {{ $show($log->changes['old'][$key] ?? null) }} <span aria-label="{{ __('أصبحت') }}">{{ app()->getLocale() === 'ar' ? '←' : '→' }}</span> {{ $show($value) }}</p>
                        @endforeach
                    @endif
                </td>
            @endif
        </tr>
    @empty
        <tr><td colspan="5" class="text-muted">{{ __('لا توجد عمليات مطابقة.') }}</td></tr>
    @endforelse
    </tbody>
</table>
