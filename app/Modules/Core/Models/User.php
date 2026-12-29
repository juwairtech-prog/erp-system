<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Support\Auditable;
use App\Modules\HR\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    use Auditable;

    protected $fillable = ['name', 'username', 'password', 'role_id', 'all_branches', 'is_active', 'must_change_password'];
    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'all_branches' => 'boolean', 'is_active' => 'boolean', 'must_change_password' => 'boolean'];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** ملف الموظف صاحب هذا الحساب. مدير النظام ليس موظفًا. */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class)->withoutGlobalScopes();
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class);
    }

    public function hasPermission(string $permission): bool
    {
        if (in_array($permission, config('erp.company_wide'), true) && ! $this->all_branches) {
            return false;
        }

        return in_array($permission, $this->role->permissions(), true);
    }

    /** الفروع النشطة التي يصل إليها المستخدم. */
    public function accessibleBranches(): Builder
    {
        return Branch::query()->where('is_active', true)->orderBy('number')
            ->unless($this->all_branches, fn ($q) => $q->whereIn('id', $this->branches()->select('branches.id')));
    }

    /** من يصل إلى فروع محددة لا يرى إلا المستخدمين المشتركين معه فيها. */
    public function scopeVisibleTo(Builder $q, User $viewer): void
    {
        if (! $viewer->all_branches) {
            $q->where('all_branches', false)
                ->whereHas('branches', fn ($b) => $b->whereIn('branches.id', $viewer->branches()->pluck('branches.id')));
        }
    }

    /** لا يدير المستخدم من هو أوسع منه فروعًا أو صلاحيات. */
    public function canManage(User $target): bool
    {
        if (! $this->hasPermission('users.manage') || ! $this->canAssignRole($target->role)) {
            return false;
        }

        return $this->all_branches || (! $target->all_branches
            && $target->branches()->pluck('branches.id')->diff($this->branches()->pluck('branches.id'))->isEmpty());
    }

    public function canAssignRole(Role $role): bool
    {
        if ($role->is_system) {
            return $this->role->is_system;
        }

        return $this->role->is_system || ((float) $role->max_discount <= (float) $this->role->max_discount && array_diff($role->permissions(), $this->role->permissions()) === []);
    }
}
