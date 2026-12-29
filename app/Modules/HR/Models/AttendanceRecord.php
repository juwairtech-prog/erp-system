<?php

namespace App\Modules\HR\Models;

use App\Modules\Core\Support\BranchScoped;
use Illuminate\Database\Eloquent\Model;

class AttendanceRecord extends Model
{
    use BranchScoped;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'absent' => 'boolean', 'excused' => 'boolean', 'overtime_hours' => 'decimal:2'];
    }
}
