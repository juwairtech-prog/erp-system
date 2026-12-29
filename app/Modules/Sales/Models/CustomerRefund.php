<?php

namespace App\Modules\Sales\Models;

use App\Modules\Accounting\Models\Account;
use App\Modules\Core\Support\BranchScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerRefund extends Model
{
    use BranchScoped;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d'];
    }

    public function auditLabel(): string
    {
        return $this->number;
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
