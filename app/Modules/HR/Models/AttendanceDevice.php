<?php

namespace App\Modules\HR\Models;

use App\Modules\Core\Support\BranchScoped;
use Illuminate\Database\Eloquent\Model;

class AttendanceDevice extends Model
{
    use BranchScoped;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'last_seen_at' => 'datetime'];
    }
}
