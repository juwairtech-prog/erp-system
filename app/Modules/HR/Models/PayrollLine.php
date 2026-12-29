<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollLine extends Model
{
    public $timestamps = false;
    protected $guarded = [];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function payroll(): BelongsTo
    {
        return $this->belongsTo(Payroll::class);
    }

    public function gross(): float
    {
        return round($this->basic + $this->housing + $this->transport + $this->other + $this->overtime + $this->bonus, 2);
    }

    public function deductions(): float
    {
        return round($this->absence + $this->lateness + $this->deduction + $this->insurance + $this->advance, 2);
    }
}
