<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Support\BranchScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class TaxRate extends Model
{
    use BranchScoped;

    protected $fillable = ['branch_id', 'rate', 'effective_date'];

    protected function casts(): array
    {
        return ['rate' => 'decimal:2', 'effective_date' => 'date:Y-m-d'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public static function rateOn(int $branchId, string $date): string
    {
        return DB::table('tax_rates')->where('branch_id', $branchId)->where('effective_date', '<=', $date)->orderByDesc('effective_date')->value('rate') ?? '0.00';
    }
}
