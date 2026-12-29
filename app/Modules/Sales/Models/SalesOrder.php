<?php

namespace App\Modules\Sales\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesOrder extends SalesDocument
{
    public const STATUSES = ['quote' => 'عرض سعر', 'approved' => 'طلب معتمد', 'delivered' => 'مسلّم بالكامل', 'closed' => 'مغلق'];

    protected $attributes = ['status' => 'quote'];

    public function lines(): HasMany
    {
        return $this->hasMany(SalesOrderLine::class)->orderBy('id');
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }
}
