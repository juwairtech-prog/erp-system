<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\TaxRate;
use App\Modules\Core\Models\Branch;
use App\Modules\Inventory\Http\StockLines;
use App\Modules\Inventory\Models\Item;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Http\SalesForm;
use App\Modules\Sales\Models\Delivery;
use App\Modules\Sales\Models\DeliveryLine;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Services\Selling;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InvoiceController
{
    public function __construct(private Selling $selling) {}

    public function index(Request $request)
    {
        $f = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'show' => ['nullable', Rule::in(['open', 'overdue'])]]);
        $docs = SalesInvoice::with('customer', 'branch')
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->whereLike('number', "%$v%")->orWhereHas('customer', fn ($s) => $s->whereLike('name', "%$v%"))))
            ->when($f['show'] ?? null, fn ($q, $v) => $q->whereRaw('total - returned - paid > 0')->when($v === 'overdue', fn ($o) => $o->where('due_date', '<', now()->format('Y-m-d'))))
            ->latest('id')->paginate(25)->withQueryString();

        return view('sales.invoices', ['docs' => $docs]);
    }

    public function create(Request $request)
    {
        if ($request->filled('delivery')) {
            $delivery = Delivery::with('lines.item.unit', 'customer', 'branch.currency')->findOrFail($request->integer('delivery'));
            $delivery->setRelation('lines', $delivery->lines->filter(fn ($l) => $l->invoiced_quantity < $l->quantity));
            abort_if($delivery->lines->isEmpty(), 404);

            return view('sales.invoice-from-delivery', SalesForm::data($delivery->branch) + ['delivery' => $delivery, 'accounts' => Account::cash()->orderBy('code')->get(), 'tax' => (float) TaxRate::rateOn($delivery->branch_id, now()->format('Y-m-d'))]);
        }
        $branch = SalesForm::branch();

        return view('sales.invoice-form', SalesForm::data($branch) + ['lines' => StockLines::old(), 'accounts' => Account::cash()->orderBy('code')->get(), 'warehouses' => Warehouse::where('branch_id', $branch->id)->where('is_active', true)->get()]);
    }

    public function store(Request $request)
    {
        if ($request->filled('delivery_id')) {
            $delivery = Delivery::findOrFail($request->integer('delivery_id'));
            $request->merge(['customer_id' => $delivery->customer_id, 'currency_code' => $delivery->currency_code,
                'lines' => collect($request->input('lines', []))->filter(fn ($l) => is_array($l) && (float) ($l['quantity'] ?? 0) > 0)->values()->all()]);
            $lines = $request->validate([
                'lines' => ['required', 'array', 'max:500'], 'lines.*.delivery_line_id' => ['required', 'integer', 'distinct', Rule::in($delivery->lines()->pluck('id'))],
                'lines.*.quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:999999999'],
            ] + SalesForm::lineRules(true))['lines'];
            $invoice = $this->selling->invoiceDeliveries($request->user(), $delivery->branch, $this->header($request), $this->taxed($request, $delivery->branch, $lines), $this->payment($request));
        } else {
            $branch = SalesForm::posted($request);
            $lines = StockLines::validate($request, extra: SalesForm::lineRules(true));
            $invoice = $this->selling->invoiceDirect($request->user(), SalesForm::warehouse($request, $branch), $this->header($request), $this->taxed($request, $branch, $lines), $this->payment($request));
        }

        return redirect()->route('sales-invoices.show', $invoice)->with('ok', __('رُحّلت الفاتورة :v1.', ['v1' => $invoice->number]));
    }

    public function show(SalesInvoice $salesInvoice)
    {
        return view('sales.invoice', ['doc' => $salesInvoice->load('lines.item.unit', 'lines.deliveryLine.delivery', 'customer', 'branch', 'user', 'entry', 'returns', 'allocations.receipt'), 'profit' => $salesInvoice->lines->sum('base_net') - $salesInvoice->lines->sum('returned_base_net') - $salesInvoice->lines->sum('cost') + $salesInvoice->lines->sum('returned_cost')]);
    }

    private function header(Request $request): array
    {
        $data = $request->validate([
            'customer_id' => SalesForm::customer(), 'date' => SalesForm::DATE, 'due_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:date'],
            'currency_code' => ['required', 'exists:currencies,code'], 'exchange_rate' => SalesForm::RATE,
            'discount' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999'], 'notes' => ['nullable', 'string', 'max:255'],
        ]);

        return ['discount' => $data['discount'] ?? 0] + $data;
    }

    /** البيع مع القبض في اللحظة نفسها. الحساب الفارغ يعني بيعًا آجلًا. */
    private function payment(Request $request): ?array
    {
        $data = $request->validate(['paid_account_id' => ['nullable', Rule::in(Account::cash()->pluck('id'))], 'paid_amount' => ['nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999999']]);

        return ($data['paid_account_id'] ?? null) ? ['account_id' => $data['paid_account_id'], 'amount' => $data['paid_amount'] ?? null] : null;
    }

    /** من لا يملك صلاحية الضريبة تُطبق عليه النسبة السارية، مهما أرسلت الشاشة. */
    private function taxed(Request $request, Branch $branch, array $lines): array
    {
        if ($request->user()->can('taxes.manage')) {
            return $lines;
        }
        $rate = TaxRate::rateOn($branch->id, $request->input('date'));
        $sources = DeliveryLine::whereIn('id', array_column($lines, 'delivery_line_id'))->pluck('item_id', 'id');
        $itemOf = fn ($l) => $l['item_id'] ?? $sources[$l['delivery_line_id']];
        $taxable = Item::whereIn('id', array_map($itemOf, $lines))->pluck('is_taxable', 'id');

        return array_map(fn ($l) => ['tax_rate' => $taxable[$itemOf($l)] ? $rate : 0] + $l, $lines);
    }
}
