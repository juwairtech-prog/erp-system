<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Modules\Accounting\Models\Account;
use App\Modules\Inventory\Http\StockLines;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\Stock;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdjustmentController
{
    public function index()
    {
        return view('inventory.adjustments', ['docs' => StockAdjustment::with('warehouse', 'branch', 'account')->latest('id')->paginate(25)]);
    }

    public function create(Request $request)
    {
        $type = $request->query('type') === 'out' ? 'out' : 'in';

        return view('inventory.adjustment-form', [
            'type' => $type, 'warehouses' => Warehouse::with('branch')->where('is_active', true)->orderBy('branch_id')->get(),
            'accounts' => Account::manual()->orderBy('code')->get(), 'default' => Account::system($type === 'in' ? 'opening_balance' : 'inventory_difference')->id,
            'lines' => StockLines::old(),
        ]);
    }

    public function store(Request $request, Stock $stock)
    {
        $type = $request->input('type') === 'out' ? 'out' : 'in';
        $lines = StockLines::validate($request, $type === 'in');
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'notes' => ['nullable', 'string', 'max:255'],
            'account_id' => ['required', Rule::in(Account::manual()->pluck('id'))],
        ]);
        $warehouse = Warehouse::findOrFail($request->integer('warehouse_id'));
        $doc = $stock->adjust($request->user(), $warehouse, $type, $data['date'], (int) $data['account_id'], $data['notes'] ?? null, $lines);

        return redirect()->route('adjustments.show', $doc)->with('ok', __('رُحّل المستند :v1.', ['v1' => $doc->number]));
    }

    public function show(StockAdjustment $adjustment)
    {
        return view('inventory.adjustment', ['doc' => $adjustment->load('lines.item.unit', 'warehouse', 'branch', 'account', 'user', 'entry')]);
    }
}
