<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WarehouseController
{
    public function index()
    {
        return view('inventory.warehouses', ['warehouses' => Warehouse::with('branch')->orderBy('branch_id')->orderBy('name')->get()]);
    }

    public function create(Request $request)
    {
        return view('inventory.warehouse-form', ['warehouse' => new Warehouse(['is_active' => true]), 'branches' => $request->user()->accessibleBranches()->get()]);
    }

    public function store(Request $request)
    {
        $branch = $request->user()->accessibleBranches()->findOrFail($request->integer('branch_id'));

        return $this->save($request, new Warehouse(['branch_id' => $branch->id]));
    }

    public function edit(Warehouse $warehouse)
    {
        return view('inventory.warehouse-form', ['warehouse' => $warehouse->load('branch'), 'branches' => collect()]);
    }

    public function update(Request $request, Warehouse $warehouse)
    {
        return $this->save($request, $warehouse);
    }

    private function save(Request $request, Warehouse $warehouse)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80', Rule::unique('warehouses')->where('branch_id', $warehouse->branch_id)->ignore($warehouse)]]);
        $active = $request->boolean('is_active');
        if ($warehouse->exists && ! $active && StockBalance::where('warehouse_id', $warehouse->id)->where('quantity', '>', 0)->exists()) {
            throw ValidationException::withMessages(['is_active' => __('في المستودع رصيد. حوّله إلى مستودع آخر قبل إيقافه.')]);
        }
        $warehouse->fill($data + ['is_active' => $active])->save();

        return redirect()->route('warehouses.index')->with('ok', __('حُفظ المستودع :v1.', ['v1' => $warehouse->name]));
    }
}
