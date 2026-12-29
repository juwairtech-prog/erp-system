<?php

namespace App\Modules\Purchasing\Models;

use App\Modules\Core\Support\Auditable;
use Illuminate\Database\Eloquent\Model;

/** قائمة موردين واحدة لكل الفروع، ورصيد كل فرع مع المورد مستقل. */
class Supplier extends Model
{
    use Auditable;

    protected $fillable = ['name', 'phone', 'tax_number', 'address', 'credit_days', 'notes', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'credit_days' => 'integer'];
    }
}
