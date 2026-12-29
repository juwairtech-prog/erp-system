<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;

class AdvanceRepayment extends Model
{
    public $timestamps = false;
    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d'];
    }
}
