<?php

namespace App\Modules\Core\Support;

/**
 * يعزل بيانات الفروع: كل جدول فيه branch_id يستخدم هذه الخاصية،
 * فتُصفّى كل قراءة تلقائيًا حسب الفرع الحالي وصلاحية المستخدم.
 */
trait BranchScoped
{
    public static function bootBranchScoped(): void
    {
        static::addGlobalScope('branch', function ($query) {
            $ids = app(CurrentBranch::class)->visibleIds();
            if ($ids !== null) {
                $query->whereIn($query->getModel()->qualifyColumn('branch_id'), $ids);
            }
        });
    }
}
