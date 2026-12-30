<?php

namespace App\Modules\Platform\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * شركة مشتركة. حالتها تُحسب من التواريخ في كل طلب، فتُغلق عند الانتهاء وتُفتح عند التجديد تلقائيًا،
 * ولا تُمس بياناتها في الحالتين.
 */
class Company extends Model
{
    public const STATES = ['active' => 'نشط', 'grace' => 'في مهلة السماح', 'expired' => 'منتهٍ', 'suspended' => 'موقوف'];

    protected $connection = 'platform';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['ends_on' => 'immutable_date:Y-m-d', 'suspended_at' => 'datetime', 'grace_days' => 'integer', 'is_ready' => 'boolean', 'design' => 'array'];
    }

    public function events(): HasMany
    {
        return $this->hasMany(CompanyEvent::class)->latest('id');
    }

    /** شركة مالك النظام: قاعدتها هي القاعدة الأساسية، ولا توقف. */
    public function isOwner(): bool
    {
        return $this->database === null;
    }

    public function state(): string
    {
        return match (true) {
            $this->suspended_at !== null => 'suspended',
            $this->ends_on === null || $this->daysLeft() >= 0 => 'active',
            $this->daysLeft() >= -$this->grace_days => 'grace',
            default => 'expired',
        };
    }

    public function isOpen(): bool
    {
        return $this->is_ready && in_array($this->state(), ['active', 'grace'], true);
    }

    /** 0 في آخر يوم من الاشتراك، وسالب بعده. null بلا انتهاء. */
    public function daysLeft(): ?int
    {
        return $this->ends_on === null ? null : (int) CarbonImmutable::today()->diffInDays(CarbonImmutable::parse($this->ends_on->format('Y-m-d')), false);
    }

    /** أيام السماح المتبقية قبل الإغلاق. */
    public function graceLeft(): int
    {
        return $this->daysLeft() + $this->grace_days;
    }
}
