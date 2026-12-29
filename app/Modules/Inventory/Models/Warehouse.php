<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Support\Auditable;
use App\Modules\Core\Support\BranchScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Warehouse extends Model
{
    use Auditable, BranchScoped;

    protected $fillable = ['branch_id', 'name', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function auditBranchId(): ?int
    {
        return $this->branch_id;
    }
}
