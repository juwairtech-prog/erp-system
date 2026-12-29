<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Models\AuditLog;
use App\Modules\Platform\Services\Tenancy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{
    public static function log(string $action, ?Model $subject = null, array $changes = [], ?int $branchId = null, ?int $userId = null): void
    {
        AuditLog::create([
            'user_id' => $userId ?? (app(Tenancy::class)->isVisiting() ? null : Auth::guard('web')->id()),
            'branch_id' => $branchId,
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => is_int($subject?->getKey()) ? $subject->getKey() : null,
            'subject_label' => $subject?->auditLabel(),
            'changes' => $changes ?: null,
            'ip' => request()->ip(),
        ]);
    }
}
