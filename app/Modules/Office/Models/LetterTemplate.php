<?php

namespace App\Modules\Office\Models;

use Illuminate\Database\Eloquent\Model;

class LetterTemplate extends Model
{
    public const TYPES = ['leave' => 'طلب إجازة', 'advance' => 'طلب سلفة', 'raise' => 'طلب زيادة راتب', 'certificate' => 'خطاب تعريف', 'resignation' => 'طلب استقالة', 'other' => 'طلب آخر', 'letter' => 'خطاب رسمي من الشركة'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
