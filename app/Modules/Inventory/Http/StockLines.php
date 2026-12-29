<?php

namespace App\Modules\Inventory\Http;

use App\Modules\Inventory\Models\Item;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** سطور الأصناف المشتركة بين مستندات المخزون. */
class StockLines
{
    public static function validate(Request $request, bool $withCost = false): array
    {
        $request->merge(['lines' => collect($request->input('lines', []))->filter(fn ($l) => is_array($l) && array_filter($l, 'filled'))->values()->all()]);

        return $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.item_id' => ['required', 'integer', 'distinct', Rule::exists('items', 'id')->where('is_active', true)],
            'lines.*.quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999999'],
            'lines.*.unit_cost' => $withCost ? ['required', 'numeric', 'decimal:0,6', 'min:0', 'max:999999999'] : ['prohibited'],
        ])['lines'];
    }

    /** يعيد السطور بعد خطأ في الإدخال مع أسماء أصنافها. */
    public static function old(): array
    {
        $lines = array_values(array_filter((array) old('lines', []), 'is_array'));
        $items = Item::whereIn('id', array_filter(array_column($lines, 'item_id'), 'is_numeric'))->get()->keyBy('id');

        return array_map(fn ($l) => $l + ['label' => isset($items[$l['item_id'] ?? 0]) ? $items[$l['item_id']]->code.' - '.$items[$l['item_id']]->name : ''], $lines) ?: [[]];
    }
}
