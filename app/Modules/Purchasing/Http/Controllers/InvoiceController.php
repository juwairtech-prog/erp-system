<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Modules\Accounting\Models\TaxRate;
use App\Modules\Inventory\Http\StockLines;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Purchasing\Http\PurchaseForm;
use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Services\Purchasing;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InvoiceController
{
    public function __construct(private Purchasing $purchasing) {}

    public function index(Request $request)
    {
        $f = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'show' => ['nullable', Rule::in(['open', 'overdue'])]]);
        $docs = PurchaseInvoice::with('supplier', 'branch')
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->whereLike('number', "%$v%")->orWhereLike('supplier_number', "%$v%")->orWhereHas('supplier', fn ($s) => $s->whereLike('name', "%$v%"))))
            ->when($f['show'] ?? null, fn ($q, $v) => $q->whereRaw('total - returned - paid > 0')->when($v === 'overdue', fn ($o) => $o->where('due_date', '<', now()->format('Y-m-d'))))
            ->latest('id')->paginate(25)->withQueryString();

        return view('purchasing.invoices', ['docs' => $docs]);
    }

    public function create(Request $request)
    {
        if ($request->filled('receipt')) {
            $receipt = GoodsReceipt::with('lines.item.unit', 'supplier', 'branch.currency')->findOrFail($request->integer('receipt'));
            $receipt->setRelation('lines', $receipt->lines->filter(fn ($l) => $l->invoiced_quantity < $l->quantity));
            abort_if($receipt->lines->isEmpty(), 404);

            return view('purchasing.invoice-from-receipt', PurchaseForm::data($receipt->branch) + ['receipt' => $receipt, 'tax' => (float) TaxRate::rateOn($receipt->branch_id, now()->format('Y-m-d'))]);
        }
        $branch = PurchaseForm::branch();

        return view('purchasing.invoice-form', PurchaseForm::data($branch) + ['lines' => StockLines::old(), 'warehouses' => Warehouse::where('branch_id', $branch->id)->where('is_active', true)->get()]);
    }

    public function store(Request $request)
    {
        if ($request->filled('receipt_id')) {
            $receipt = GoodsReceipt::findOrFail($request->integer('receipt_id'));
            $request->merge(['supplier_id' => $receipt->supplier_id, 'currency_code' => $receipt->currency_code,
                'lines' => collect($request->input('lines', []))->filter(fn ($l) => is_array($l) && (float) ($l['quantity'] ?? 0) > 0)->values()->all()]);
            $lines = $request->validate([
                'lines' => ['required', 'array', 'max:500'], 'lines.*.receipt_line_id' => ['required', 'integer', 'distinct', Rule::in($receipt->lines()->pluck('id'))],
                'lines.*.quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999999'],
            ] + PurchaseForm::lineRules(true))['lines'];
            $invoice = $this->purchasing->invoiceReceipts($request->user(), $receipt->branch, $this->header($request), $lines);
        } else {
            $branch = PurchaseForm::posted($request);
            $lines = StockLines::validate($request, extra: PurchaseForm::lineRules(true));
            $invoice = $this->purchasing->invoiceDirect($request->user(), PurchaseForm::warehouse($request, $branch), $this->header($request), $lines);
        }

        return redirect()->route('purchase-invoices.show', $invoice)->with('ok', __('رُحّلت الفاتورة :v1.', ['v1' => $invoice->number]));
    }

    public function show(PurchaseInvoice $purchaseInvoice)
    {
        return view('purchasing.invoice', ['doc' => $purchaseInvoice->load('lines.item.unit', 'lines.receiptLine.receipt', 'supplier', 'branch', 'user', 'entry', 'returns', 'allocations.payment')]);
    }

    private function header(Request $request): array
    {
        $data = $request->validate([
            'supplier_id' => PurchaseForm::supplier(), 'date' => PurchaseForm::DATE, 'due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:date'],
            'supplier_number' => ['required', 'string', 'max:60', Rule::unique('purchase_invoices')->where('supplier_id', $request->input('supplier_id'))],
            'currency_code' => ['required', 'exists:currencies,code'], 'exchange_rate' => PurchaseForm::RATE,
            'discount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999'], 'notes' => ['nullable', 'string', 'max:255'],
        ]);

        return ['discount' => $data['discount'] ?? 0] + $data;
    }
}
