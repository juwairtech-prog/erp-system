<?php

namespace App\Modules\Sales\Http;

use App\Modules\Accounting\Models\ExchangeRate;
use App\Modules\Accounting\Models\TaxRate;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Currency;
use App\Modules\Core\Support\CurrentBranch;
use App\Modules\Sales\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** بيانات وقواعد مشتركة بين نماذج البيع. */
class SalesForm
{
    public const DATE = ['required', 'date_format:Y-m-d', 'before_or_equal:today'];
    public const RATE = ['nullable', 'numeric', 'decimal:0,8', 'gt:0', 'max:999999999'];

    public static function branch(): Branch
    {
        return app(CurrentBranch::class)->branch()?->loadMissing('currency')
            ?? throw ValidationException::withMessages(['branch' => __('اختر الفرع من أعلى الصفحة أولًا.')])->redirectTo(url()->previous(route('home')) === url()->current() ? route('home') : url()->previous(route('home')));
    }

    public static function data(Branch $branch): array
    {
        return [
            'branch' => $branch, 'currencies' => Currency::all(), 'customers' => Customer::where('is_active', true)->orderBy('name')->orderByDesc('is_cash')->get(['id', 'name', 'credit_days', 'price_type', 'is_cash']),
            'rates' => ExchangeRate::query()->where('branch_id', $branch->id)->orderBy('effective_date')->get()->map(fn ($r) => ['currency' => $r->currency_code, 'date' => $r->effective_date->format('Y-m-d'), 'rate' => (float) $r->rate]),
            'taxes' => TaxRate::query()->where('branch_id', $branch->id)->orderBy('effective_date')->get()->map(fn ($r) => ['date' => $r->effective_date->format('Y-m-d'), 'rate' => (float) $r->rate]),
        ];
    }

    public static function customer(): array
    {
        return ['required', Rule::exists('customers', 'id')->where('is_active', true)];
    }

    public static function lineRules(bool $tax): array
    {
        return [
            'lines.*.unit_price' => ['required', 'numeric', 'decimal:0,4', 'min:0', 'max:999999999'],
            'lines.*.discount_percent' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,100'],
        ] + ($tax ? ['lines.*.tax_rate' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,100']] : []);
    }

    /** الكميات المدخلة حسب رقم السطر، بلا الفارغة. */
    public static function quantities(Request $request): array
    {
        return array_filter($request->validate(['quantity' => ['required', 'array', 'max:500'], 'quantity.*' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:999999999']])['quantity'], 'filled');
    }

    public static function warehouse(Request $request, Branch $branch): \App\Modules\Inventory\Models\Warehouse
    {
        return \App\Modules\Inventory\Models\Warehouse::where('branch_id', $branch->id)->findOrFail($request->integer('warehouse_id'));
    }

    /** الفرع من الشاشة نفسها، حتى لو تغير الفرع الحالي في نافذة أخرى. */
    public static function posted(Request $request): Branch
    {
        return $request->user()->accessibleBranches()->findOrFail($request->integer('branch_id'));
    }
}
