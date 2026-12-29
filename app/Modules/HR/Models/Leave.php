<?php

namespace App\Modules\HR\Models;

use App\Modules\Core\Support\BranchScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Leave extends Model
{
    use BranchScoped;

    public const TYPES = ['annual' => 'سنوية', 'sick' => 'مرضية', 'unpaid' => 'بلا راتب', 'other' => 'أخرى مدفوعة'];
    public const STATUSES = ['pending' => 'بانتظار الموافقة', 'approved' => 'مقبولة', 'rejected' => 'مرفوضة'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['from_date' => 'immutable_date:Y-m-d', 'to_date' => 'immutable_date:Y-m-d'];
    }

    public function auditLabel(): string
    {
        return $this->employee->name.' '.$this->from_date->format('Y-m-d');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
