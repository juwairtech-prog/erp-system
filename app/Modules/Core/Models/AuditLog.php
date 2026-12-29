<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Support\BranchScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** سجل للإضافة فقط: لا يُعدَّل ولا يُحذف من النظام. */
class AuditLog extends Model
{
    use BranchScoped;

    public const UPDATED_AT = null;
    protected $guarded = [];

    protected function casts(): array
    {
        return ['changes' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('سجل العمليات لا يُعدَّل.'));
        static::deleting(fn () => throw new LogicException('سجل العمليات لا يُحذف.'));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
