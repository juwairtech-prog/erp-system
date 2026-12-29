<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Core\Support\BranchScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class JournalLine extends Model
{
    use BranchScoped;

    public $timestamps = false;
    protected $fillable = ['branch_id', 'account_id', 'description', 'currency_code', 'exchange_rate', 'foreign_debit', 'foreign_credit', 'debit', 'credit', 'party_type', 'party_id'];

    protected function casts(): array
    {
        return ['exchange_rate' => 'decimal:8', 'foreign_debit' => 'decimal:2', 'foreign_credit' => 'decimal:2', 'debit' => 'decimal:2', 'credit' => 'decimal:2'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** المورد أو العميل الذي يخصه السطر. */
    public function party(): MorphTo
    {
        return $this->morphTo();
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }
}
