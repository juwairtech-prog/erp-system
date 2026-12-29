<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Modules\Accounting\Models\Account;
use App\Modules\Sales\Http\SalesForm;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\CustomerReceipt;
use App\Modules\Sales\Services\Selling;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CollectionController
{
    public function __construct(private Selling $selling) {}

    public function index()
    {
        return view('sales.collections', ['docs' => CustomerReceipt::with('customer', 'branch', 'account')->latest('id')->paginate(25)]);
    }

    public function create(Request $request)
    {
        $branch = SalesForm::branch();
        $invoice = $request->filled('invoice') ? SalesInvoice::findOrFail($request->integer('invoice')) : null;

        return view('sales.collection-form', SalesForm::data($branch) + [
            'accounts' => Account::cash()->orderBy('code')->get(), 'chosen' => $invoice,
            'open' => SalesInvoice::where('branch_id', $branch->id)->whereRaw('total - returned - paid > 0')->orderBy('due_date')->orderBy('id')->get()
                ->map(fn ($i) => ['id' => $i->id, 'customer' => $i->customer_id, 'currency' => $i->currency_code, 'number' => $i->number, 'date' => $i->due_date->format('Y-m-d'), 'due' => $i->due()]),
        ]);
    }

    public function store(Request $request)
    {
        $branch = SalesForm::posted($request);
        $data = $request->validate([
            'customer_id' => SalesForm::customer(), 'date' => SalesForm::DATE, 'currency_code' => ['required', 'exists:currencies,code'], 'exchange_rate' => SalesForm::RATE,
            'account_id' => ['required', Rule::in(Account::cash()->pluck('id'))], 'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999999'],
            'reference' => ['nullable', 'string', 'max:60'], 'notes' => ['nullable', 'string', 'max:255'],
            'allocations' => ['array', 'max:500'], 'allocations.*' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999'],
        ]);
        $receipt = $this->selling->collect($request->user(), $branch, collect($data)->except('allocations')->all(), array_filter($data['allocations'] ?? [], 'filled'));

        return redirect()->route('collections.show', $receipt)->with('ok', __('رُحّل سند القبض :v1.', ['v1' => $receipt->number]));
    }

    public function show(CustomerReceipt $receipt)
    {
        $left = $receipt->unallocated();

        return view('sales.collection', [
            'doc' => $receipt->load('customer', 'branch', 'account', 'allocations.invoice', 'refunds.account', 'user', 'entry'), 'left' => $left, 'accounts' => $left > 0 ? Account::cash()->orderBy('code')->get() : collect(),
            'open' => $left > 0 ? SalesInvoice::where($receipt->only('branch_id', 'customer_id', 'currency_code'))->whereRaw('total - returned - paid > 0')->orderBy('due_date')->orderBy('id')->get() : collect(),
        ]);
    }

    public function allocate(Request $request, CustomerReceipt $receipt)
    {
        $data = $request->validate(['date' => SalesForm::DATE, 'allocations' => ['required', 'array', 'max:500'], 'allocations.*' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999']]);
        $this->selling->allocate($request->user(), $receipt, $data['date'], array_filter($data['allocations'], 'filled'));

        return back()->with('ok', __('وُزّعت الدفعة على الفواتير.'));
    }

    public function refund(Request $request, CustomerReceipt $receipt)
    {
        $data = $request->validate(['date' => SalesForm::DATE, 'exchange_rate' => SalesForm::RATE, 'account_id' => ['required', Rule::in(Account::cash()->pluck('id'))], 'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999999']]);
        $doc = $this->selling->refund($request->user(), $receipt, $data['date'], $data['amount'], (int) $data['account_id'], $data['exchange_rate'] ?? null);

        return back()->with('ok', __('رُد المبلغ للعميل بالسند :v1.', ['v1' => $doc->number]));
    }

    public function cancel(Request $request, CustomerReceipt $receipt)
    {
        $date = $request->validate(['date' => SalesForm::DATE])['date'];
        $this->selling->cancelReceipt($request->user(), $receipt, $date);

        return back()->with('ok', __('أُلغي السند :v1 وعاد الدين على الفواتير.', ['v1' => $receipt->number]));
    }
}
