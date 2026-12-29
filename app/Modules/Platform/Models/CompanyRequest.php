<?php

namespace App\Modules\Platform\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** طلب من شركة مشتركة إلى مزود النظام. */
class CompanyRequest extends Model
{
    public const TYPES = ['renew' => 'تجديد الاشتراك', 'upgrade' => 'ترقية الباقة', 'support' => 'مساعدة فنية'];
    public const STATUSES = ['open' => 'بانتظار الرد', 'closed' => 'تم الرد'];

    protected $connection = 'platform';
    protected $guarded = [];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
