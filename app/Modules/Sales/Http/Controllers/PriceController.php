<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Support\CurrentBranch;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\ItemCategory;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Sales\Http\SalesForm;
use App\Modules\Sales\Models\ItemPrice;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** أسعار البيع لكل صنف وفرع، بعملة الفرع وقبل الضريبة. */
class PriceController
{
    public const ROUNDING = ['0.01', '0.05', '0.1', '0.5', '1', '5', '10', '50', '100', '500', '1000'];

    public function index(Request $request, CurrentBranch $current)
    {
        $branch = SalesForm::branch();
        $f = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'category_id' => ['nullable', 'integer'], 'missing' => ['nullable', 'boolean']]);
        $items = Item::query()->with('unit')->where('is_active', true)
            ->when($f['q'] ?? null, fn ($q, $v) => $q->search($v))->when($f['category_id'] ?? null, fn ($q, $v) => $q->where('category_id', $v))
            ->when($f['missing'] ?? null, fn ($q) => $q->whereNotIn('id', ItemPrice::where('branch_id', $branch->id)->whereNotNull('retail')->select('item_id')))
            ->orderBy('code')->paginate(30)->withQueryString();

        return view('sales.prices', [
            'branch' => $branch, 'items' => $items, 'categories' => ItemCategory::orderBy('name')->get(),
            'prices' => ItemPrice::where('branch_id', $branch->id)->whereIn('item_id', $items->modelKeys())->get()->keyBy('item_id'),
            'costs' => $request->user()->can('inventory.cost') ? $this->costs($branch, $items->modelKeys()) : null,
            'others' => $current->available()->where('id', '!=', $branch->id)->where('currency_code', $branch->currency_code),
        ]);
    }

    public function update(Request $request)
    {
        $branch = SalesForm::posted($request);
        $rule = ['nullable', 'numeric', 'decimal:0,4', 'gt:0', 'max:999999999'];
        $rows = $request->validate(['prices' => ['required', 'array', 'max:100'], 'prices.*.retail' => $rule, 'prices.*.wholesale' => $rule])['prices'];
        $rows = array_intersect_key($rows, Item::whereIn('id', array_keys($rows))->pluck('id', 'id')->all());
        $count = $this->store($branch, $rows);

        return back()->with('ok', __('حُفظت أسعار :v1 صنف.', ['v1' => $count]));
    }

    /** السعر = متوسط التكلفة × (1 + النسبة)، مقربًا إلى أعلى. */
    public function suggest(Request $request)
    {
        $branch = SalesForm::posted($request);
        $d = $request->validate(['percent' => ['required', 'numeric', 'decimal:0,2', 'between:0,1000'], 'round' => ['required', Rule::in(self::ROUNDING)], 'target' => ['required', Rule::in(['retail', 'wholesale'])], 'category_id' => ['nullable', 'integer']]);
        $ids = Item::where('is_active', true)->when($d['category_id'] ?? null, fn ($q, $v) => $q->where('category_id', $v))->pluck('id')->all();
        $existing = ItemPrice::where('branch_id', $branch->id)->whereNotNull($d['target'])->pluck($d['target'], 'item_id');
        $factor = BigDecimal::of($d['percent'])->plus(100);
        $rows = [];
        foreach ($this->costs($branch, $ids) as $id => $cost) {
            if ($cost > 0 && ($request->boolean('replace') || ! isset($existing[$id]))) {
                $price = BigDecimal::of($cost)->multipliedBy($factor)->dividedBy(BigDecimal::of($d['round'])->multipliedBy(100), 0, RoundingMode::Ceiling)->multipliedBy($d['round']);
                $rows[$id] = [$d['target'] => (string) $price];
            }
        }
        $count = $this->store($branch, $rows);

        return back()->with('ok', $count ? __('سُعّر :v1 صنف. راجع الأسعار قبل البيع.', ['v1' => $count]) : __('لا توجد أصناف لها تكلفة وتحتاج إلى تسعير.'));
    }

    public function copy(Request $request)
    {
        $branch = SalesForm::posted($request);
        $targets = $request->user()->accessibleBranches()->where('currency_code', $branch->currency_code)->whereKeyNot($branch->id)
            ->whereIn('id', $request->validate(['branches' => ['required', 'array']])['branches'])->get();
        $rows = app(CurrentBranch::class)->asSystem(fn () => ItemPrice::where('branch_id', $branch->id)->get()->mapWithKeys(fn ($p) => [$p->item_id => $p->only('retail', 'wholesale')])->all());
        DB::transaction(fn () => $targets->each(fn ($t) => $this->store($t, $rows)));

        return back()->with('ok', __('نُسخت الأسعار إلى :v1.', ['v1' => $targets->pluck('name')->join('، ')]));
    }

    /** @param array<int, array{retail?: ?string, wholesale?: ?string}> $rows */
    private function store(Branch $branch, array $rows): int
    {
        return app(CurrentBranch::class)->asSystem(fn () => DB::transaction(function () use ($branch, $rows) {
            $old = ItemPrice::where('branch_id', $branch->id)->whereIn('item_id', array_keys($rows))->get()->keyBy('item_id');
            $codes = Item::whereIn('id', array_keys($rows))->pluck('code', 'id');
            $changes = [];
            foreach ($rows as $id => $row) {
                $price = $old[$id] ?? new ItemPrice(['branch_id' => $branch->id, 'item_id' => $id]);
                foreach ($row as $k => $v) {
                    if (($price->$k === null || $v === null) ? $price->$k !== $v : ! BigDecimal::of($price->$k)->isEqualTo($v)) {
                        $changes[$codes[$id]][] = __($k === 'retail' ? 'تجزئة' : 'جملة').': '.($price->$k === null ? '-' : (float) $price->$k).' ← '.($v === null ? '-' : (float) $v);
                        $price->$k = $v;
                    }
                }
                if ($price->isDirty(['retail', 'wholesale'])) {
                    $price->save();
                }
            }
            // السجل يحفظ أول 50 صنفًا حتى لا يكبر بلا حد
            if ($changes) {
                AuditLogger::log('prices_changed', null, ['new' => ['items' => collect($changes)->take(50)->map(fn ($c, $code) => $code.' '.implode(', ', $c))->values()->all()]], $branch->id);
            }

            return count($changes);
        }));
    }

    /** @return array<int, float> متوسط تكلفة كل صنف في الفرع */
    private function costs(Branch $branch, array $ids): array
    {
        return StockBalance::query()->where('branch_id', $branch->id)->whereIn('item_id', $ids)->where('quantity', '>', 0)
            ->groupBy('item_id')->selectRaw('item_id, SUM(value) / SUM(quantity) as cost')->pluck('cost', 'item_id')->map(fn ($c) => round((float) $c, 4))->all();
    }
}
