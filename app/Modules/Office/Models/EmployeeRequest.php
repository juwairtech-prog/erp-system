<?php

namespace App\Modules\Office\Models;

use App\Modules\Core\Models\User;
use App\Modules\Core\Support\BranchScoped;
use App\Modules\HR\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeRequest extends Model
{
    use BranchScoped;

    public const TYPES = ['leave' => 'طلب إجازة', 'advance' => 'طلب سلفة', 'raise' => 'طلب زيادة راتب', 'certificate' => 'خطاب تعريف', 'resignation' => 'طلب استقالة', 'bank' => 'تعديل الحساب البنكي', 'other' => 'طلب آخر'];
    public const STATUSES = ['pending' => 'بانتظار الموافقة', 'approved' => 'مقبول', 'rejected' => 'مرفوض', 'cancelled' => 'ملغى'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['data' => 'array', 'decided_at' => 'datetime'];
    }

    public function auditLabel(): string
    {
        return $this->subject.' - '.$this->employee->name;
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScopes();
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
