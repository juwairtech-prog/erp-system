<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Modules\Core\Services\AuditLogger;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\ItemCategory;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\Stock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CountController
{
    public function __construct(private Stock $stock) {}

    public function index()
    {
        return view('inventory.counts', ['docs' => StockCount::with('warehouse', 'branch')->withCount('lines')->latest('id')->paginate(25)]);
    }

    public function create()
    {
        return view('inventory.count-form', ['warehouses' => Warehouse::with('branch')->where('is_active', true)->orderBy('branch_id')->get(), 'categories' => ItemCategory::orderBy('name')->get()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'notes' => ['nullable', 'string', 'max:255'],
            'scope' => ['required', Rule::in(['stock', 'all'])], 'category_id' => ['nullable', 'exists:item_categories,id'],
        ]);
        $warehouse = Warehouse::findOrFail($request->integer('warehouse_id'));

        $count = DB::transaction(function () use ($request, $data, $warehouse) {
            $count = StockCount::create(['branch_id' => $warehouse->branch_id, 'warehouse_id' => $warehouse->id, 'date' => $data['date'], 'notes' => $data['notes'] ?? null, 'user_id' => $request->user()->id]);
            $items = DB::table('items')->leftJoin('stock_balances as b', fn ($j) => $j->on('b.item_id', '=', 'items.id')->where('b.warehouse_id', $warehouse->id))
                ->when($data['category_id'] ?? null, fn ($q, $v) => $q->where('items.category_id', $v))
                ->where(fn ($q) => $data['scope'] === 'all' ? $q->where('items.is_active', true)->orWhere('b.quantity', '>', 0) : $q->where('b.quantity', '>', 0))
                ->orderBy('items.code')->selectRaw('?, items.id, COALESCE(b.quantity, 0)', [$count->id]);
            DB::table('stock_count_lines')->insertUsing(['stock_count_id', 'item_id', 'system_quantity'], $items);
            AuditLogger::log('created', $count, [], $count->branch_id);

            return $count;
        });

        return redirect()->route('counts.show', $count)->with('ok', __('بدأ الجرد. أدخل الكميات الفعلية ثم احفظ كل صفحة.'));
    }

    public function show(Request $request, StockCount $count)
    {
        $f = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'show' => ['nullable', Rule::in(['uncounted', 'different'])]]);
        $lines = $count->lines()->with('item.unit')->join('items', 'items.id', '=', 'stock_count_lines.item_id')->select('stock_count_lines.*')
            ->when($f['q'] ?? null, fn ($q, $v) => $q->whereHas('item', fn ($i) => $i->search($v)))
            ->when(($f['show'] ?? null) === 'uncounted', fn ($q) => $q->whereNull('counted_quantity'))
            ->when(($f['show'] ?? null) === 'different', fn ($q) => $q->whereNotNull('counted_quantity')->whereColumn('counted_quantity', '<>', 'system_quantity'))
            ->orderBy('items.code')->paginate(50)->withQueryString();

        return view('inventory.count', [
            'doc' => $count->load('warehouse', 'branch', 'user', 'entry'), 'lines' => $lines,
            'stats' => $count->lines()->toBase()->selectRaw('COUNT(*) as total, COUNT(counted_quantity) as counted, COALESCE(SUM(counted_quantity <> system_quantity), 0) as different')->first(),
        ]);
    }

    /** ورقة الجرد الميداني: بلا كميات دفترية حتى يكون العد مستقلًا. */
    public function sheet(StockCount $count)
    {
        return view('inventory.count-sheet', ['doc' => $count->load('warehouse', 'branch'), 'lines' => $count->lines()->with('item.unit')->get()->sortBy('item.code')]);
    }

    public function update(Request $request, StockCount $count)
    {
        $data = $request->validate([
            'counted' => ['array', 'max:100'], 'counted.*' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:999999999'],
            'add_item_id' => ['nullable', Rule::exists('items', 'id')->where('is_active', true)],
        ]);
        DB::transaction(function () use ($count, $data) {
            $doc = StockCount::query()->lockForUpdate()->findOrFail($count->id);
            abort_if($doc->status !== 'draft', 403);
            foreach ($data['counted'] ?? [] as $id => $quantity) {
                $doc->lines()->whereKey($id)->update(['counted_quantity' => $quantity]);
            }
            if ($data['add_item_id'] ?? null) {
                $quantity = DB::table('stock_balances')->where('warehouse_id', $doc->warehouse_id)->where('item_id', $data['add_item_id'])->value('quantity') ?? 0;
                $doc->lines()->firstOrCreate(['item_id' => $data['add_item_id']], ['system_quantity' => $quantity]);
            }
        });

        $added = ($data['add_item_id'] ?? null) ? Item::find($data['add_item_id']) : null;

        return $added ? redirect()->route('counts.show', [$count, 'q' => $added->code])->with('ok', __('أُضيف الصنف :v1 إلى الجرد. أدخل كميته.', ['v1' => $added->code])) : back()->with('ok', 'حُفظت الكميات.');
    }

    public function refresh(StockCount $count)
    {
        abort_if($count->status !== 'draft', 403);
        $changed = $this->stock->refreshCount($count);

        return back()->with('ok', __('حُدّث الرصيد الدفتري لعدد :v1 من الأصناف. راجع كمياتها المجرودة.', ['v1' => $changed]));
    }

    public function post(Request $request, StockCount $count)
    {
        $count = $this->stock->postCount($request->user(), $count);

        return redirect()->route('counts.show', $count)->with('ok', __('رُحّل الجرد :v1 وعُدّل المخزون.', ['v1' => $count->number]));
    }

    public function destroy(StockCount $count)
    {
        DB::transaction(function () use ($count) {
            $doc = StockCount::query()->lockForUpdate()->findOrFail($count->id);
            abort_if($doc->status !== 'draft', 403);
            AuditLogger::log('deleted', $doc, [], $doc->branch_id);
            $doc->delete();
        });

        return redirect()->route('counts.index')->with('ok', __('حُذف الجرد غير المرحّل.'));
    }
}
