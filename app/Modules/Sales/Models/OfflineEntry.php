<?php

namespace App\Modules\Sales\Models;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\BranchScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** عملية سُجلت على جهاز بلا اتصال، ثم وصلت إلى الخادم. */
class OfflineEntry extends Model
{
    use BranchScoped;

    public const TYPES = ['sale' => 'بيع نقدي', 'count' => 'كمية جرد'];
    public const STATUSES = ['done' => 'سُجلت', 'review' => 'تحتاج إلى مراجعة', 'dropped' => 'استُبعدت'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['payload' => 'array', 'made_at' => 'immutable_datetime'];
    }

    public function auditLabel(): string
    {
        return $this->reference;
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
