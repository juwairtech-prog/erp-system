<?php

namespace App\Modules\Purchasing\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplierPayment extends PurchaseDocument
{
    public function allocations(): HasMany
    {
        return $this->hasMany(SupplierPaymentAllocation::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Accounting\Models\Account::class);
    }

    /** دفعة مقدمة لم توزع على فاتورة بعد. */
    public function unallocated(): float
    {
        return $this->status === 'posted' ? round($this->amount - $this->allocations()->sum('amount'), 2) : 0.0;
    }
}
