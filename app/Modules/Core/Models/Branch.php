<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Support\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Branch extends Model
{
    use Auditable;

    protected $fillable = ['number', 'name', 'country_code', 'currency_code', 'tax_rate', 'tax_number', 'phone', 'address', 'is_active', 'closed_through'];

    protected function casts(): array
    {
        return ['number' => 'integer', 'tax_rate' => 'decimal:2', 'is_active' => 'boolean', 'closed_through' => 'date:Y-m-d'];
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'country_code');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code');
    }

    public function auditBranchId(): ?int
    {
        return $this->id;
    }
}
