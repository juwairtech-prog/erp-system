<?php

namespace App\Modules\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyEvent extends Model
{
    public const UPDATED_AT = null;
    public const TYPES = ['created' => 'إنشاء الشركة', 'renewed' => 'تجديد', 'edited' => 'تعديل البيانات', 'suspended' => 'إيقاف', 'resumed' => 'إعادة تشغيل', 'password_reset' => 'إعادة تعيين كلمة مرور المدير'];

    protected $connection = 'platform';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['from_date' => 'date:Y-m-d', 'to_date' => 'date:Y-m-d', 'created_at' => 'datetime'];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(PlatformAdmin::class, 'platform_admin_id');
    }
}
