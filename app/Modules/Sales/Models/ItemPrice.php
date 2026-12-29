<?php

namespace App\Modules\Sales\Models;

use App\Modules\Core\Support\BranchScoped;
use App\Modules\Inventory\Models\Item;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** سعر الصنف في فرع واحد، بعملة الفرع وقبل الضريبة. */
class ItemPrice extends Model
{
    use BranchScoped;

    protected $guarded = [];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /** سعر الجملة لعميل الجملة، وإن لم يُسجَّل فسعر التجزئة. */
    public function for(string $type): ?string
    {
        return $type === 'wholesale' ? $this->wholesale ?? $this->retail : $this->retail;
    }
}
