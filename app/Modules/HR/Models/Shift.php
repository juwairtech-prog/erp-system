<?php

namespace App\Modules\HR\Models;

use Illuminate\Database\Eloquent\Model;

class Shift extends Model
{
    public const DAYS = [6 => 'السبت', 0 => 'الأحد', 1 => 'الاثنين', 2 => 'الثلاثاء', 3 => 'الأربعاء', 4 => 'الخميس', 5 => 'الجمعة'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['counts_overtime' => 'boolean'];
    }

    /** @return list<int> */
    public function off(): array
    {
        return $this->off_days === '' ? [] : array_map('intval', explode(',', $this->off_days));
    }
}
