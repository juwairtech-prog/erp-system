<?php

namespace App\Modules\Sales\Models;

use App\Modules\Core\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/** قائمة عملاء واحدة لكل الفروع، ورصيد كل فرع مع العميل مستقل. */
class Customer extends Model
{
    use Auditable;

    public const PRICE_TYPES = ['retail' => 'تجزئة', 'wholesale' => 'جملة'];

    protected $fillable = ['price_type', 'credit_limit', 'credit_currency', 'name', 'phone', 'tax_number', 'address', 'credit_days', 'notes', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_cash' => 'boolean', 'credit_limit' => 'decimal:2', 'credit_days' => 'integer'];
    }
}
