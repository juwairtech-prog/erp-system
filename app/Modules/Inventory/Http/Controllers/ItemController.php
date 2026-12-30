<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\StoredFile;
use App\Modules\Core\Services\Storage;
use App\Modules\Core\Support\CurrentBranch;
use App\Modules\Core\Support\Picture;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\ItemCategory;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Inventory\Support\Barcode;
use App\Modules\Sales\Models\ItemPrice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ItemController
{
    public function index(Request $request)
    {
        $f = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'category_id' => ['nullable', 'integer'], 'low' => ['nullable', 'boolean']]);
        $items = Item::query()->with('unit', 'category')->withSum('balances as stock', 'quantity')
            ->when($f['q'] ?? null, fn ($q, $v) => $q->search($v))
            ->when($f['category_id'] ?? null, fn ($q, $v) => $q->where('category_id', $v))
            ->when($f['low'] ?? null, fn ($q) => $q->where('reorder_level', '>', 0)->where('is_active', true)
                ->where('reorder_level', '>=', StockBalance::query()->selectRaw('COALESCE(SUM(quantity), 0)')->whereColumn('item_id', 'items.id')))
            ->orderBy('code')->paginate(30)->withQueryString();

        return view('inventory.items', ['items' => $items, 'categories' => ItemCategory::orderBy('name')->get()]);
    }

    /** بحث سريع لسطور المستندات. */
    public function search(Request $request)
    {
        $user = $request->user();
        abort_unless($user->can('inventory.view') || $user->can('sales.order') || $user->can('sales.invoice') || $user->can('purchases.order') || $user->can('purchases.invoice'), 403);
        $term = $request->string('q')->trim()->limit(100, '')->value();
        if ($term === '') {
            return response()->json([]);
        }
        $items = Item::query()->with('unit')->where('is_active', true)->search($term)->orderByRaw('code_key = ? DESC', [Item::key($term)])->orderBy('code')->limit(15)->get();
        $stock = StockBalance::query()->whereIn('item_id', $items->modelKeys())
            ->when($request->filled('warehouse_id'), fn ($q) => $q->where('warehouse_id', $request->integer('warehouse_id')))
            ->groupBy('item_id')->selectRaw('item_id, SUM(quantity) as total')->pluck('total', 'item_id');

        // نطاق الفرع يمنع قراءة أسعار فرع غير مسموح
        $sale = $request->filled('branch_id');
        $prices = $sale ? ItemPrice::where('branch_id', $request->integer('branch_id'))->whereIn('item_id', $items->modelKeys())->get()->keyBy('item_id') : collect();
        $costs = $sale && $user->can('inventory.cost') ? StockBalance::query()->where('branch_id', $request->integer('branch_id'))->whereIn('item_id', $items->modelKeys())->where('quantity', '>', 0)
            ->groupBy('item_id')->selectRaw('item_id, SUM(value) / SUM(quantity) as cost')->pluck('cost', 'item_id') : collect();

        return response()->json($items->map(fn ($i) => [
            'prices' => ['retail' => ($p = $prices->get($i->id))?->retail === null ? null : (float) $p->retail, 'wholesale' => $p?->wholesale === null ? null : (float) $p->wholesale],
            'cost' => isset($costs[$i->id]) ? round((float) $costs[$i->id], 2) : null, 'id' => $i->id, 'code' => $i->code, 'name' => $i->name, 'unit' => __($i->unit->name), 'taxable' => $i->is_taxable, 'stock' => (float) ($stock[$i->id] ?? 0)]));
    }

    public function barcode()
    {
        return response()->json(['barcode' => Barcode::reserve(1)[0]]);
    }

    /** يراها كل من يبحث عن الأصناف في عمله. */
    public function photo(Request $request, Storage $storage, Item $item)
    {
        abort_unless(collect(['inventory.view', 'items.manage', 'sales.order', 'sales.invoice', 'purchases.order', 'purchases.invoice'])->contains(fn ($p) => $request->user()->can($p)), 403);

        return $storage->response(StoredFile::findOrFail((int) $item->photo_id), true);
    }

    public function show(Request $request, Item $item)
    {
        $item->load('unit', 'category', 'numbers', 'vehicles', 'itemAttributes');

        return view('inventory.item', [
            'item' => $item,
            'balances' => $item->balances()->with('warehouse.branch.currency')->where('quantity', '>', 0)->get(),
            'prices' => ItemPrice::where('item_id', $item->id)->whereIn('branch_id', app(CurrentBranch::class)->available()->modelKeys())->get()->keyBy('branch_id'), 'branches' => app(CurrentBranch::class)->available(),
            'alternatives' => $item->alternatives()->withSum('balances as stock', 'quantity')->orderBy('code')->get(),
            'movements' => StockMovement::with('warehouse')->where('item_id', $item->id)->latest('id')->paginate(25),
        ]);
    }

    public function create()
    {
        return $this->form(new Item(['is_active' => true, 'is_taxable' => true, 'reorder_level' => 0]));
    }

    public function store(Request $request)
    {
        return $this->save($request, new Item);
    }

    public function edit(Item $item)
    {
        return $this->form($item);
    }

    public function update(Request $request, Item $item)
    {
        return $this->save($request, $item);
    }

    private function form(Item $item)
    {
        return view('inventory.item-form', [
            'item' => $item, 'units' => Unit::orderBy('id')->get(), 'categories' => ItemCategory::orderBy('name')->get(),
            'parts' => Setting::get('business_type') !== 'general',
            'numbers' => old('numbers', $item->exists ? $item->numbers()->get(['number', 'brand'])->toArray() : []),
            'vehicles' => old('vehicles', $item->exists ? $item->vehicles()->get(['make', 'model', 'year_from', 'year_to'])->toArray() : []),
            'attributes' => old('attributes', $item->exists ? $item->itemAttributes()->get(['name', 'value'])->toArray() : []),
            'alternatives' => old('alternatives', $item->exists ? $item->alternatives()->orderBy('code')->pluck('code')->join(', ') : ''),
        ]);
    }

    private function save(Request $request, Item $item)
    {
        foreach (['numbers', 'vehicles', 'attributes'] as $group) {
            $request->merge([$group => collect($request->input($group, []))->filter(fn ($r) => is_array($r) && array_filter($r, 'filled'))->values()->all()]);
        }
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', Rule::unique('items')->ignore($item)],
            'name' => ['required', 'string', 'max:150'],
            'barcode' => ['nullable', 'string', 'max:40', Rule::unique('items')->ignore($item)],
            'brand' => ['nullable', 'string', 'max:60'],
            'unit_id' => ['required', 'exists:units,id'],
            'category' => ['nullable', 'string', 'max:80'],
            'reorder_level' => ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:999999999'],
            'notes' => ['nullable', 'string', 'max:255'],
            'numbers' => ['array', 'max:50'], 'numbers.*.number' => ['required', 'string', 'max:60'], 'numbers.*.brand' => ['nullable', 'string', 'max:60'],
            'vehicles' => ['array', 'max:100'], 'vehicles.*.make' => ['required', 'string', 'max:60'], 'vehicles.*.model' => ['nullable', 'string', 'max:60'],
            'vehicles.*.year_from' => ['nullable', 'integer', 'between:1950,2100'], 'vehicles.*.year_to' => ['nullable', 'integer', 'between:1950,2100', 'gte:vehicles.*.year_from'],
            'attributes' => ['array', 'max:50'], 'attributes.*.name' => ['required', 'string', 'max:60'], 'attributes.*.value' => ['required', 'string', 'max:120'],
            'alternatives' => ['nullable', 'string', 'max:1000'], 'photo' => ['nullable', ...Picture::RULES],
        ]);

        if (Item::key($data['code']) === '') {
            throw ValidationException::withMessages(['code' => __('رمز الصنف يحتاج إلى حرف أو رقم.')]);
        }
        if (Item::where('code_key', Item::key($data['code']))->when($item->exists, fn ($q) => $q->whereKeyNot($item->id))->exists()) {
            throw ValidationException::withMessages(['code' => __('يوجد صنف بالرمز نفسه مع اختلاف الشرطات أو المسافات.')]);
        }
        $codes = array_values(array_unique(array_filter(array_map('trim', preg_split('/[,،\n]+/u', $data['alternatives'] ?? '')))));
        $found = Item::whereIn('code_key', array_map(Item::key(...), $codes))->when($item->exists, fn ($q) => $q->whereKeyNot($item->id))->pluck('id', 'code_key');
        $missing = array_filter($codes, fn ($c) => ! isset($found[Item::key($c)]));
        if ($missing) {
            throw ValidationException::withMessages(['alternatives' => __('رموز بديلة غير موجودة: ').implode('، ', $missing)]);
        }

        $old = $item->photo_id;
        // الصورة اختيارية: بلا ملف جديد ولا طلب إزالة تبقى كما هي
        $photo = $request->hasFile('photo') ? app(Storage::class)->save('item.jpg', 'image/jpeg', Picture::fit($request->file('photo'), 1200), $request->user()->id)->id : ($request->boolean('remove_photo') ? null : $old);
        DB::transaction(function () use ($request, $item, $data, $found, $photo) {
            $category = filled($data['category'] ?? null) ? ItemCategory::firstOrCreate(['name' => trim($data['category'])])->id : null;
            $item->fill(collect($data)->only(['code', 'name', 'barcode', 'brand', 'unit_id', 'notes'])->all() + [
                'photo_id' => $photo, 'category_id' => $category, 'reorder_level' => $data['reorder_level'] ?? 0, 'is_active' => $request->boolean('is_active'), 'is_taxable' => $request->boolean('is_taxable'),
            ])->save();

            $item->numbers()->delete();
            $item->numbers()->createMany(array_map(fn ($n) => ['number' => $n['number'], 'number_key' => Item::key($n['number']), 'brand' => $n['brand'] ?? null], $data['numbers']));
            $item->vehicles()->delete();
            $item->vehicles()->createMany($data['vehicles']);
            $item->itemAttributes()->delete();
            $item->itemAttributes()->createMany($data['attributes']);

            // البديل متبادل: إن كان أ بديلًا لـ ب فإن ب بديل لـ أ.
            DB::table('item_alternatives')->where('item_id', $item->id)->orWhere('alternative_id', $item->id)->delete();
            foreach ($found as $id) {
                DB::table('item_alternatives')->insert([['item_id' => $item->id, 'alternative_id' => $id], ['item_id' => $id, 'alternative_id' => $item->id]]);
            }
        });

        if ($old && $old !== $photo && ($file = StoredFile::find($old))) {
            app(Storage::class)->forget($file);
        }

        return redirect()->route('items.show', $item)->with('ok', __('حُفظ الصنف :v1.', ['v1' => $item->code]));
    }
}
