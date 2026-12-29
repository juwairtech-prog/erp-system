<?php

namespace App\Modules\HR\Models;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Support\BranchScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** مسير رواتب فرع واحد لشهر واحد. */
class Payroll extends Model
{
    use BranchScoped;

    public const STATUSES = ['draft' => 'مسودة', 'posted' => 'مرحّل، لم يُصرف', 'paid' => 'مصروف'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['month' => 'immutable_date:Y-m-d'];
    }

    public function auditLabel(): string
    {
        return $this->month->format('Y-m');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollLine::class)->orderBy('id');
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'payment_entry_id');
    }
}
