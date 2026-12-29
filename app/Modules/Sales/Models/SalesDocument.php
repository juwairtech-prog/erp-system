<?php

namespace App\Modules\Sales\Models;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\BranchScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** المشترك بين مستندات البيع: الفرع والعميل والعملة والقيد. */
abstract class SalesDocument extends Model
{
    use BranchScoped;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'due_date' => 'date:Y-m-d', 'valid_until' => 'date:Y-m-d'];
    }

    public function auditLabel(): string
    {
        return $this->number;
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }
}
