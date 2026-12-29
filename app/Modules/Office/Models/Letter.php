<?php

namespace App\Modules\Office\Models;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Support\Auditable;
use App\Modules\Core\Support\BranchScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Letter extends Model
{
    use Auditable, BranchScoped;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d'];
    }

    public function auditLabel(): string
    {
        return $this->number;
    }

    public function auditBranchId(): ?int
    {
        return $this->branch_id;
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
