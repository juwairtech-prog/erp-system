<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\CurrentBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** يراه الفرع المرسل والفرع المستلم فقط. */
class StockTransfer extends Model
{
    public const STATUSES = ['sent' => 'بالطريق', 'received' => 'مستلم', 'cancelled' => 'ملغى'];

    protected $guarded = [];
    protected $attributes = ['status' => 'sent'];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'closed_date' => 'date:Y-m-d', 'total' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('branch', function ($q) {
            $ids = app(CurrentBranch::class)->visibleIds();
            if ($ids !== null) {
                $q->where(fn ($w) => $w->whereIn('from_branch_id', $ids)->orWhereIn('to_branch_id', $ids));
            }
        });
    }

    public function auditLabel(): string
    {
        return $this->number;
    }

    public function lines(): HasMany
    {
        return $this->hasMany(StockTransferLine::class);
    }

    public function fromBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'from_branch_id');
    }

    public function toBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'to_branch_id');
    }

    public function fromWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'from_warehouse_id')->withoutGlobalScope('branch');
    }

    public function toWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'to_warehouse_id')->withoutGlobalScope('branch');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function sentEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'sent_entry_id');
    }

    public function receivedEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'received_entry_id');
    }
}
