<?php

namespace App\Modules\Core\Support;

use App\Modules\Core\Services\AuditLogger;

/** يسجل الإضافة والتعديل والحذف تلقائيًا، دون كلمات المرور. */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn ($m) => AuditLogger::log('created', $m, ['new' => self::auditable($m->getAttributes())], $m->auditBranchId()));

        static::updated(function ($m) {
            $new = self::auditable($m->getChanges());
            if ($new !== []) {
                AuditLogger::log('updated', $m, ['old' => array_intersect_key($m->getRawOriginal(), $new), 'new' => $new], $m->auditBranchId());
            }
        });

        static::deleted(fn ($m) => AuditLogger::log('deleted', $m, ['old' => self::auditable($m->getRawOriginal())], null));
    }

    public function auditLabel(): ?string
    {
        return $this->getAttributes()['name'] ?? null;
    }

    public function auditBranchId(): ?int
    {
        return app(CurrentBranch::class)->id();
    }

    private static function auditable(array $values): array
    {
        return array_diff_key($values, array_flip(['password', 'remember_token', 'card_token', 'created_at', 'updated_at']));
    }
}
