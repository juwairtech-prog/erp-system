@php($show = fn ($v) => is_array($v) ? (implode('، ', array_map(fn ($x) => $labels['permissions'][$x] ?? $x, $v)) ?: 'لا شيء') : (is_bool($v) ? ($v ? 'نعم' : 'لا') : ($v ?? 'فارغ')))
<table class="table">
    <thead><tr><th>الوقت</th><th>المستخدم</th><th>العملية</th><th>الفرع</th>@if ($details)<th>التفاصيل</th>@endif</tr></thead>
    <tbody>
    @forelse ($logs as $log)
        <tr>
            <td class="num whitespace-nowrap"><bdi dir="ltr">{{ $log->created_at->format('Y-m-d H:i') }}</bdi></td>
            <td>{{ $log->user?->name ?? 'النظام' }}</td>
            <td>{{ $labels['actions'][$log->action] ?? $log->action }} @if ($log->subject_type && ! in_array($log->action, ['login', 'logout'])){{ $labels['subjects'][$log->subject_type] ?? $log->subject_type }}: {{ $log->subject_label }}@endif</td>
            <td>{{ $log->branch?->name ?? 'عام' }}</td>
            @if ($details)
                <td class="text-sm">
                    @if ($log->changes && $log->action !== 'created')
                        @foreach ($log->changes['new'] ?? [] as $key => $value)
                            <p><span class="text-muted">{{ $labels['fields'][$key] ?? $key }}:</span> {{ $show($log->changes['old'][$key] ?? null) }} <span aria-label="أصبحت">←</span> {{ $show($value) }}</p>
                        @endforeach
                    @endif
                </td>
            @endif
        </tr>
    @empty
        <tr><td colspan="5" class="text-muted">لا توجد عمليات مطابقة.</td></tr>
    @endforelse
    </tbody>
</table>
