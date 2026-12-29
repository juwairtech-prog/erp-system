<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Modules\Accounting\Models\Account;
use App\Modules\Purchasing\Http\PurchaseForm;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\SupplierPayment;
use App\Modules\Purchasing\Services\Purchasing;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PaymentController
{
    public function __construct(private Purchasing $purchasing) {}

    public function index()
    {
        return view('purchasing.payments', ['docs' => SupplierPayment::with('supplier', 'branch', 'account')->latest('id')->paginate(25)]);
    }

    public function create(Request $request)
    {
        $branch = PurchaseForm::branch();
        $invoice = $request->filled('invoice') ? PurchaseInvoice::findOrFail($request->integer('invoice')) : null;

        return view('purchasing.payment-form', PurchaseForm::data($branch) + [
            'accounts' => Account::cash()->orderBy('code')->get(), 'chosen' => $invoice,
            'open' => PurchaseInvoice::where('branch_id', $branch->id)->whereRaw('total - returned - paid > 0')->orderBy('due_date')->orderBy('id')->get()
                ->map(fn ($i) => ['id' => $i->id, 'supplier' => $i->supplier_id, 'currency' => $i->currency_code, 'number' => $i->number, 'ref' => $i->supplier_number, 'date' => $i->due_date->format('Y-m-d'), 'due' => $i->due()]),
        ]);
    }

    public function store(Request $request)
    {
        $branch = PurchaseForm::posted($request);
        $data = $request->validate([
            'supplier_id' => PurchaseForm::supplier(), 'date' => PurchaseForm::DATE, 'currency_code' => ['required', 'exists:currencies,code'], 'exchange_rate' => PurchaseForm::RATE,
            'account_id' => ['required', Rule::in(Account::cash()->pluck('id'))], 'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999999'],
            'reference' => ['nullable', 'string', 'max:60'], 'notes' => ['nullable', 'string', 'max:255'],
            'allocations' => ['array', 'max:500'], 'allocations.*' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999'],
        ]);
        $payment = $this->purchasing->pay($request->user(), $branch, collect($data)->except('allocations')->all(), array_filter($data['allocations'] ?? [], 'filled'));

        return redirect()->route('payments.show', $payment)->with('ok', __('رُحّل سند الصرف :v1.', ['v1' => $payment->number]));
    }

    public function show(SupplierPayment $payment)
    {
        $left = $payment->unallocated();

        return view('purchasing.payment', [
            'doc' => $payment->load('supplier', 'branch', 'account', 'allocations.invoice', 'user', 'entry'), 'left' => $left,
            'open' => $left > 0 ? PurchaseInvoice::where($payment->only('branch_id', 'supplier_id', 'currency_code'))->whereRaw('total - returned - paid > 0')->orderBy('due_date')->orderBy('id')->get() : collect(),
        ]);
    }

    public function allocate(Request $request, SupplierPayment $payment)
    {
        $data = $request->validate(['date' => PurchaseForm::DATE, 'allocations' => ['required', 'array', 'max:500'], 'allocations.*' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999']]);
        $this->purchasing->allocate($request->user(), $payment, $data['date'], array_filter($data['allocations'], 'filled'));

        return back()->with('ok', __('وُزّعت الدفعة على الفواتير.'));
    }

    public function cancel(Request $request, SupplierPayment $payment)
    {
        $date = $request->validate(['date' => PurchaseForm::DATE])['date'];
        $this->purchasing->cancelPayment($request->user(), $payment, $date);

        return back()->with('ok', __('أُلغي السند :v1 وعاد الدين على الفواتير.', ['v1' => $payment->number]));
    }
}
