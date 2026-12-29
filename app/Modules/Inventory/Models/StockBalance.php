<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Core\Support\BranchScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** تُحدَّث من خدمة Stock فقط. متوسط التكلفة = القيمة ÷ الكمية. */
class StockBalance extends Model
{
    use BranchScoped;

    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = null;

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'value' => 'decimal:2'];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
