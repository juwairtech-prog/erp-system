<?php

namespace App\Modules\Purchasing\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends PurchaseDocument
{
    public const STATUSES = ['draft' => 'مسودة', 'approved' => 'معتمد', 'received' => 'مستلم بالكامل', 'closed' => 'مغلق'];

    protected $attributes = ['status' => 'draft'];

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class)->orderBy('id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class);
    }
}
