<?php

namespace App\Modules\HR\Models;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\Auditable;
use App\Modules\Core\Support\BranchScoped;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Employee extends Model
{
    use Auditable, BranchScoped;

    /** حقول لا يراها ولا يغيرها إلا صاحب صلاحية الرواتب */
    public const SALARY = ['basic', 'housing', 'transport', 'other', 'insurance_employee', 'insurance_employer'];

    protected $guarded = [];
    protected $hidden = ['card_token'];

    protected function casts(): array
    {
        return ['hired_on' => 'immutable_date:Y-m-d', 'left_on' => 'immutable_date:Y-m-d', 'card_issued_on' => 'immutable_date:Y-m-d'] + array_fill_keys(self::SALARY, 'decimal:2');
    }

    public function auditBranchId(): ?int
    {
        return $this->branch_id;
    }

    /** على رأس العمل اليوم. */
    public function scopeWorking(Builder $q): void
    {
        $q->where(fn ($w) => $w->whereNull('left_on')->orWhere('left_on', '>=', now()->format('Y-m-d')));
    }

    public function isWorking(): bool
    {
        return ! $this->left_on || $this->left_on->format('Y-m-d') >= now()->format('Y-m-d');
    }

    public function photoUrl(): ?string
    {
        return $this->photo_id ? route('photo', $this->id, false).'?v='.$this->photo_id : null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function leaves(): HasMany
    {
        return $this->hasMany(Leave::class);
    }

    public function advances(): HasMany
    {
        return $this->hasMany(SalaryAdvance::class);
    }

    /** الرقم الوظيفي التالي في الشركة كلها. */
    public static function nextNumber(): string
    {
        return (string) ((int) self::withoutGlobalScopes()->selectRaw('MAX(CAST(number AS UNSIGNED)) as n')->value('n') + 1);
    }

    public function salary(): float
    {
        return round($this->basic + $this->housing + $this->transport + $this->other, 2);
    }

    /** رصيد الإجازة السنوية: المكتسب منذ التعيين + الافتتاحي - المأخوذ. */
    public function leaveBalance(): float
    {
        $until = min($this->left_on ?? CarbonImmutable::today(), CarbonImmutable::today());
        $earned = max(0, $this->hired_on->diffInDays($until)) / 365 * $this->annual_leave;

        return round($earned + $this->opening_leave - $this->leaves()->withoutGlobalScopes()->where('type', 'annual')->where('status', 'approved')->sum('days'), 1);
    }
}
