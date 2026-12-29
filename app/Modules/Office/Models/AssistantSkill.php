<?php

namespace App\Modules\Office\Models;

use Illuminate\Database\Eloquent\Model;

class AssistantSkill extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
