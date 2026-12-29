<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;

/** عطلة رسمية لفرع، أو لكل الفروع إن كان الفرع فارغًا. */
class Holiday extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['from_date' => 'immutable_date:Y-m-d', 'to_date' => 'immutable_date:Y-m-d'];
    }
}
