<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Core\Support\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/** دليل حسابات واحد لكل الفروع، حتى يمكن تجميع قوائمها. */
class Account extends Model
{
    use Auditable;

    public const TYPES = ['asset' => 'أصول', 'liability' => 'التزامات', 'equity' => 'حقوق ملكية', 'revenue' => 'إيرادات', 'expense' => 'مصروفات'];

    protected $fillable = ['code', 'name', 'parent_id', 'type', 'is_group', 'is_active'];

    protected function casts(): array
    {
        return ['is_group' => 'boolean', 'is_active' => 'boolean', 'parent_id' => 'integer'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function scopePostable(Builder $q): void
    {
        $q->where('is_group', false)->where('is_active', true);
    }

    /** حساب المخزون يتحرك من مستندات المخزون فقط، حتى يبقى مطابقًا لقيمتها. */
    public function scopeManual(Builder $q): void
    {
        $q->postable()->where(fn ($w) => $w->whereNull('system_key')->orWhereNot('system_key', 'inventory'));
    }

    /** حسابات النقد والبنوك التي يُدفع منها: أصول عادية ليست حسابات أطراف أو مخزون أو ضريبة. */
    public function scopeCash(Builder $q): void
    {
        $q->manual()->where('type', 'asset')->where(fn ($w) => $w->whereNull('system_key')->orWhereIn('system_key', ['cash', 'bank', 'employee_advances']));
    }

    /** يُفحص في كل الفروع، لا في الفرع الحالي وحده. */
    public function hasMovements(): bool
    {
        return DB::table('journal_lines')->where('account_id', $this->id)->exists();
    }

    public static function system(string $key): self
    {
        return static::query()->where('system_key', $key)->sole();
    }
}
