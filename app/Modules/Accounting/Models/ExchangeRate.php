<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Currency;
use App\Modules\Core\Support\BranchScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** قيمة وحدة واحدة من العملة الأجنبية بعملة الفرع، ابتداءً من تاريخ محدد. */
class ExchangeRate extends Model
{
    use BranchScoped;

    protected $fillable = ['branch_id', 'currency_code', 'effective_date', 'rate'];

    protected function casts(): array
    {
        return ['effective_date' => 'date:Y-m-d', 'rate' => 'decimal:8'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_code');
    }

    public static function rateOn(int $branchId, string $currency, string $date): ?string
    {
        return static::query()->where('branch_id', $branchId)->where('currency_code', $currency)
            ->where('effective_date', '<=', $date)->orderByDesc('effective_date')->first()?->rate;
    }
}
