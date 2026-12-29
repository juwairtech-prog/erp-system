<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Modules\Inventory\Http\StockLines;
use App\Modules\Purchasing\Http\PurchaseForm;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Services\Purchasing;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrderController
{
    public function __construct(private Purchasing $purchasing) {}

    public function index(Request $request)
    {
        $f = $request->validate(['status' => ['nullable', Rule::in(array_keys(PurchaseOrder::STATUSES))]]);

        return view('purchasing.orders', ['docs' => PurchaseOrder::with('supplier', 'branch')->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))->latest('id')->paginate(25)->withQueryString()]);
    }

    public function create()
    {
        return $this->form(new PurchaseOrder(['date' => now()->format('Y-m-d')]), PurchaseForm::branch());
    }

    public function edit(PurchaseOrder $purchaseOrder)
    {
        abort_if($purchaseOrder->status !== 'draft', 403);

        return $this->form($purchaseOrder, $purchaseOrder->branch->loadMissing('currency'));
    }

    public function store(Request $request)
    {
        return $this->save($request, PurchaseForm::posted($request));
    }

    public function update(Request $request, PurchaseOrder $purchaseOrder)
    {
        return $this->save($request, $purchaseOrder->branch, $purchaseOrder);
    }

    public function show(PurchaseOrder $purchaseOrder)
    {
        return view('purchasing.order', ['doc' => $purchaseOrder->load('lines.item.unit', 'supplier', 'branch', 'user', 'receipts')]);
    }

    public function status(Request $request, PurchaseOrder $purchaseOrder)
    {
        $status = $request->validate(['status' => ['required', Rule::in(['approved', 'closed'])]])['status'];
        $this->purchasing->setOrderStatus($request->user(), $purchaseOrder, $status);

        return back()->with('ok', $status === 'approved' ? __('اعتُمد أمر الشراء. يمكن استلام بضاعته الآن.') : __('أُغلق أمر الشراء.'));
    }

    private function save(Request $request, $branch, ?PurchaseOrder $order = null)
    {
        $lines = StockLines::validate($request, extra: PurchaseForm::lineRules(false));
        $data = $request->validate([
            'supplier_id' => PurchaseForm::supplier(), 'date' => PurchaseForm::DATE, 'expected_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date'],
            'currency_code' => ['required', 'exists:currencies,code'], 'notes' => ['nullable', 'string', 'max:255'],
        ]);
        $order = $this->purchasing->saveOrder($request->user(), $branch, $data, $lines, $order);

        return redirect()->route('purchase-orders.show', $order)->with('ok', __('حُفظ أمر الشراء :v1. اعتمده حتى يمكن الاستلام.', ['v1' => $order->number]));
    }

    private function form(PurchaseOrder $order, $branch)
    {
        $lines = $order->exists ? $order->lines->map(fn ($l) => ['item_id' => $l->item_id, 'quantity' => (float) $l->quantity, 'unit_price' => (float) $l->unit_price, 'discount_percent' => (float) $l->discount_percent ?: ''])->all() : [];

        return view('purchasing.order-form', PurchaseForm::data($branch) + ['order' => $order, 'lines' => StockLines::old($lines)]);
    }
}
