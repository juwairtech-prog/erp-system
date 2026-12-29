<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Core\Support\BranchScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** سجل حركة المخزون: للإضافة فقط. */
class StockMovement extends Model
{
    use BranchScoped;

    public const UPDATED_AT = null;
    public const TYPES = ['in' => 'إدخال', 'out' => 'إخراج', 'transfer_out' => 'تحويل صادر', 'transfer_in' => 'تحويل وارد', 'transfer_back' => 'إلغاء تحويل', 'count' => 'تسوية جرد', 'purchase' => 'شراء', 'purchase_return' => 'مرتجع شراء', 'sale' => 'بيع', 'sale_return' => 'مرتجع بيع', 'revalue' => 'تعديل تكلفة'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'quantity' => 'decimal:3', 'value' => 'decimal:2', 'balance_quantity' => 'decimal:3', 'balance_value' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('حركة المخزون لا تُعدَّل.'));
        static::deleting(fn () => throw new LogicException('حركة المخزون لا تُحذف.'));
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }
}
