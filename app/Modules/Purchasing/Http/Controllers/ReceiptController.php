<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\ExchangeRate;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Purchasing\Http\PurchaseForm;
use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\Services\Purchasing;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReceiptController
{
    public function __construct(private Purchasing $purchasing) {}

    public function index(Request $request)
    {
        return view('purchasing.receipts', [
            'docs' => GoodsReceipt::with('supplier', 'branch', 'warehouse')->withExists(['lines as pending' => fn ($q) => $q->whereColumn('invoiced_quantity', '<', 'quantity')])
                ->when($request->boolean('pending'), fn ($q) => $q->whereHas('lines', fn ($l) => $l->whereColumn('invoiced_quantity', '<', 'quantity')))->latest('id')->paginate(25)->withQueryString(),
            'orders' => PurchaseOrder::with('supplier')->where('status', 'approved')->latest('id')->limit(20)->get(),
        ]);
    }

    public function create(Request $request)
    {
        $order = PurchaseOrder::with('lines.item.unit', 'supplier', 'branch.currency')->findOrFail($request->integer('order'));
        abort_if($order->status !== 'approved', 404);

        return view('purchasing.receipt-form', [
            'order' => $order, 'warehouses' => Warehouse::where('branch_id', $order->branch_id)->where('is_active', true)->get(),
            'rate' => $order->currency_code === $order->branch->currency_code ? null : (float) ExchangeRate::rateOn($order->branch_id, $order->currency_code, now()->format('Y-m-d')),
        ]);
    }

    public function store(Request $request)
    {
        $order = PurchaseOrder::findOrFail($request->integer('order_id'));
        $data = $request->validate(['date' => PurchaseForm::DATE, 'exchange_rate' => PurchaseForm::RATE, 'notes' => ['nullable', 'string', 'max:255']]);
        $receipt = $this->purchasing->receiveOrder($request->user(), $order, PurchaseForm::warehouse($request, $order->branch), $data['date'], $data['exchange_rate'] ?? null, $data['notes'] ?? null, PurchaseForm::quantities($request));

        return redirect()->route('receipts.show', $receipt)->with('ok', __('سُجّل الاستلام :v1 ودخلت الكميات إلى المخزون.', ['v1' => $receipt->number]));
    }

    public function show(GoodsReceipt $receipt)
    {
        return view('purchasing.receipt', [
            'doc' => $receipt->load('lines.item.unit', 'supplier', 'branch', 'warehouse', 'order', 'user', 'entry', 'costs.supplier', 'costs.account'),
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->get(), 'accounts' => Account::cash()->orderBy('code')->get(),
        ]);
    }

    public function cost(Request $request, GoodsReceipt $receipt)
    {
        $data = $request->validate([
            'date' => PurchaseForm::DATE, 'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'not_in:0', 'between:-999999999,999999999'], 'tax' => ['nullable', 'numeric', 'decimal:0,2', 'between:-999999999,999999999'],
            'payer' => ['required', 'string', 'regex:/^[sa]:[0-9]+$/'],
        ]);
        [$kind, $id] = explode(':', $data['payer']);
        $request->merge([$kind === 's' ? 'supplier_id' : 'account_id' => $id]);
        $side = $request->validate($kind === 's' ? ['supplier_id' => PurchaseForm::supplier()] : ['account_id' => ['required', Rule::in(Account::cash()->pluck('id'))]]);
        $cost = $this->purchasing->addCost($request->user(), $receipt, $side + ['tax' => $data['tax'] ?? 0] + collect($data)->except('payer')->all());

        return back()->with('ok', __('وُزّع المصروف :v1 على أصناف الاستلام.', ['v1' => $cost->number]));
    }
}
