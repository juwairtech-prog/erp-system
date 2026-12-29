<?php

namespace App\Modules\Core\Models;

use App\Modules\Core\Support\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Role extends Model
{
    use Auditable;

    protected $fillable = ['name', 'max_discount'];

    private ?array $permissionCache = null;

    protected function casts(): array
    {
        return ['is_system' => 'boolean', 'max_discount' => 'decimal:2'];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return list<string> دور مدير النظام يملك كل الصلاحيات، بما فيها ما يُضاف لاحقًا. */
    public function permissions(): array
    {
        if ($this->is_system) {
            return self::allPermissions();
        }

        return $this->permissionCache ??= DB::table('role_permissions')
            ->where('role_id', $this->id)->orderBy('permission')->pluck('permission')->all();
    }

    public function syncPermissions(array $permissions): void
    {
        $permissions = array_values(array_unique($permissions));
        DB::table('role_permissions')->where('role_id', $this->id)->delete();
        DB::table('role_permissions')->insert(array_map(fn ($p) => ['role_id' => $this->id, 'permission' => $p], $permissions));
        $this->permissionCache = null;
    }

    /** @return list<string> */
    public static function allPermissions(): array
    {
        return array_keys(array_merge(...array_values(config('erp.permissions'))));
    }
}
