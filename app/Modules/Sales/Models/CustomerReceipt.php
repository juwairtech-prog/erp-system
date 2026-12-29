<?php

namespace App\Modules\Sales\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerReceipt extends SalesDocument
{
    public function allocations(): HasMany
    {
        return $this->hasMany(CustomerReceiptAllocation::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Accounting\Models\Account::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(CustomerRefund::class);
    }

    /** دفعة مقدمة لم توزع على فاتورة بعد. */
    public function unallocated(): float
    {
        return $this->status === 'posted' ? round($this->amount - $this->allocations()->sum('amount') - $this->refunds()->sum('amount'), 2) : 0.0;
    }
}
