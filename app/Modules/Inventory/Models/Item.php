<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Core\Support\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** بطاقة صنف واحدة لكل الفروع. الكميات والتكلفة لكل مستودع في StockBalance. */
class Item extends Model
{
    use Auditable;

    protected $fillable = ['code', 'name', 'barcode', 'brand', 'category_id', 'unit_id', 'reorder_level', 'notes', 'is_active', 'is_taxable', 'photo_id'];

    public function photoUrl(): ?string
    {
        return $this->photo_id ? route('items.photo', $this->id, false).'?v='.$this->photo_id : null;
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_taxable' => 'boolean', 'reorder_level' => 'decimal:3'];
    }

    protected static function booted(): void
    {
        static::saving(fn ($i) => $i->code_key = self::key($i->code));
    }

    /** يوحد كتابة رقم القطعة: 04465-60280 و 0446560280 سواء. */
    public static function key(string $number): string
    {
        return preg_replace('/[^\p{L}\p{N}]/u', '', mb_strtoupper($number));
    }

    public function scopeSearch(Builder $q, string $term): void
    {
        $key = self::key($term);
        $q->where(function ($w) use ($term, $key) {
            $w->whereLike('items.name', "%$term%")->orWhere('barcode', $term)->orWhereLike('items.brand', "%$term%")
                ->orWhereHas('vehicles', fn ($v) => $v->whereLike('make', "%$term%")->orWhereLike('model', "%$term%"));
            if ($key !== '') {
                $w->orWhereLike('code_key', "%$key%")->orWhereHas('numbers', fn ($n) => $n->whereLike('number_key', "%$key%"));
            }
        });
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ItemCategory::class, 'category_id');
    }

    public function numbers(): HasMany
    {
        return $this->hasMany(ItemNumber::class);
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(ItemVehicle::class);
    }

    public function itemAttributes(): HasMany
    {
        return $this->hasMany(ItemAttribute::class);
    }

    public function alternatives(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'item_alternatives', 'item_id', 'alternative_id');
    }

    /** يطبق نطاق الفرع الحالي تلقائيًا. */
    public function balances(): HasMany
    {
        return $this->hasMany(StockBalance::class);
    }
}
