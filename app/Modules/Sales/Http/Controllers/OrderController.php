<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Modules\Inventory\Http\StockLines;
use App\Modules\Sales\Http\SalesForm;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Services\Selling;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrderController
{
    public function __construct(private Selling $selling) {}

    public function index(Request $request)
    {
        $f = $request->validate(['status' => ['nullable', Rule::in(array_keys(SalesOrder::STATUSES))]]);

        return view('sales.orders', ['docs' => SalesOrder::with('customer', 'branch')->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))->latest('id')->paginate(25)->withQueryString()]);
    }

    public function create()
    {
        return $this->form(new SalesOrder(['date' => now()->format('Y-m-d')]), SalesForm::branch());
    }

    public function edit(SalesOrder $salesOrder)
    {
        abort_if($salesOrder->status !== 'quote', 403);

        return $this->form($salesOrder, $salesOrder->branch->loadMissing('currency'));
    }

    public function store(Request $request)
    {
        return $this->save($request, SalesForm::posted($request));
    }

    public function update(Request $request, SalesOrder $salesOrder)
    {
        return $this->save($request, $salesOrder->branch, $salesOrder);
    }

    public function show(SalesOrder $salesOrder)
    {
        return view('sales.order', ['doc' => $salesOrder->load('lines.item.unit', 'customer', 'branch', 'user', 'deliveries')]);
    }

    public function status(Request $request, SalesOrder $salesOrder)
    {
        $status = $request->validate(['status' => ['required', Rule::in(['approved', 'closed'])]])['status'];
        $this->selling->setOrderStatus($request->user(), $salesOrder, $status);

        return back()->with('ok', $status === 'approved' ? __('اعتُمد الطلب. يمكن تسليم بضاعته الآن.') : __('أُغلق الطلب.'));
    }

    private function save(Request $request, $branch, ?SalesOrder $order = null)
    {
        $lines = StockLines::validate($request, extra: SalesForm::lineRules(false));
        $data = $request->validate([
            'customer_id' => SalesForm::customer(), 'date' => SalesForm::DATE, 'valid_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date'],
            'currency_code' => ['required', 'exists:currencies,code'], 'notes' => ['nullable', 'string', 'max:255'],
        ]);
        $order = $this->selling->saveOrder($request->user(), $branch, $data, $lines, $order);

        return redirect()->route('sales-orders.show', $order)->with('ok', __('حُفظ عرض السعر :v1. اعتمده ليصبح طلبًا يمكن تسليمه.', ['v1' => $order->number]));
    }

    private function form(SalesOrder $order, $branch)
    {
        $lines = $order->exists ? $order->lines->map(fn ($l) => ['item_id' => $l->item_id, 'quantity' => (float) $l->quantity, 'unit_price' => (float) $l->unit_price, 'discount_percent' => (float) $l->discount_percent ?: ''])->all() : [];

        return view('sales.order-form', SalesForm::data($branch) + ['order' => $order, 'lines' => StockLines::old($lines)]);
    }
}
