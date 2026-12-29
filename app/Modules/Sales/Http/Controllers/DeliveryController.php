<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Http\SalesForm;
use App\Modules\Sales\Models\Delivery;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Services\Selling;
use Illuminate\Http\Request;

class DeliveryController
{
    public function __construct(private Selling $selling) {}

    public function index(Request $request)
    {
        return view('sales.deliveries', [
            'docs' => Delivery::with('customer', 'branch', 'warehouse')->withExists(['lines as pending' => fn ($q) => $q->whereColumn('invoiced_quantity', '<', 'quantity')])
                ->when($request->boolean('pending'), fn ($q) => $q->whereHas('lines', fn ($l) => $l->whereColumn('invoiced_quantity', '<', 'quantity')))->latest('id')->paginate(25)->withQueryString(),
            'orders' => SalesOrder::with('customer')->where('status', 'approved')->latest('id')->limit(20)->get(),
        ]);
    }

    public function create(Request $request)
    {
        $order = SalesOrder::with('lines.item.unit', 'customer', 'branch.currency')->findOrFail($request->integer('order'));
        abort_if($order->status !== 'approved', 404);

        return view('sales.delivery-form', [
            'order' => $order, 'warehouses' => Warehouse::where('branch_id', $order->branch_id)->where('is_active', true)->get(),
        ]);
    }

    public function store(Request $request)
    {
        $order = SalesOrder::findOrFail($request->integer('order_id'));
        $data = $request->validate(['date' => SalesForm::DATE, 'notes' => ['nullable', 'string', 'max:255']]);
        $delivery = $this->selling->deliverOrder($request->user(), $order, SalesForm::warehouse($request, $order->branch), $data['date'], $data['notes'] ?? null, SalesForm::quantities($request));

        return redirect()->route('deliveries.show', $delivery)->with('ok', __('سُجّل التسليم :v1 وخرجت الكميات من المخزون.', ['v1' => $delivery->number]));
    }

    public function show(Delivery $delivery)
    {
        return view('sales.delivery', [
            'doc' => $delivery->load('lines.item.unit', 'customer', 'branch', 'warehouse', 'order', 'user', 'entry'),
        ]);
    }
}
