<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\BranchScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/** القيد المرحّل لا يُعدَّل ولا يُحذف، بل يُعكس بقيد جديد. */
class JournalEntry extends Model
{
    use BranchScoped;

    protected $fillable = ['branch_id', 'date', 'description', 'source_type', 'source_id', 'created_by'];
    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'posted_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn ($e) => $e->getOriginal('status') !== 'posted' ?: throw new LogicException('القيد المرحّل لا يُعدَّل.'));
        static::deleting(fn ($e) => $e->getOriginal('status') !== 'posted' ?: throw new LogicException('القيد المرحّل لا يُحذف.'));
    }

    public function isPosted(): bool
    {
        return $this->status === 'posted';
    }

    public function auditLabel(): string
    {
        return $this->number ?? 'مسودة '.$this->id;
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class)->orderBy('id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    public function reversedBy(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_id');
    }
}
