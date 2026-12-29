<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\JournalLine;
use App\Modules\Accounting\Services\LedgerReport;
use App\Modules\Core\Models\Currency;
use App\Modules\Core\Support\CurrentBranch;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomerController
{
    public function index(Request $request)
    {
        $q = $request->string('q')->trim()->limit(100, '')->value();
        $customers = Customer::query()->when($q, fn ($b) => $b->where(fn ($w) => $w->whereLike('name', "%$q%")->orWhereLike('phone', "%$q%")->orWhere('tax_number', $q)))->orderByDesc('is_cash')->orderBy('name')->paginate(30)->withQueryString();

        return view('sales.customers', [
            'customers' => $customers,
            'balances' => $this->receivable()->where('party_type', 'customer')->whereIn('party_id', $customers->modelKeys())->groupBy('party_id', 'b.currency_code')
                ->selectRaw('party_id, b.currency_code, SUM(journal_lines.debit - journal_lines.credit) as balance')->toBase()->get()->groupBy('party_id'),
            'loose' => $this->receivable()->whereNull('party_id')->groupBy('b.currency_code')->selectRaw('b.currency_code, SUM(journal_lines.debit - journal_lines.credit) as balance')->toBase()->get()->filter(fn ($r) => abs($r->balance) >= 0.005),
        ]);
    }

    public function show(Request $request, Customer $customer, LedgerReport $report, CurrentBranch $current)
    {
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'], 'currency' => ['nullable', 'exists:currencies,code']]);
        $codes = $current->branch() ? [$current->branch()->currency_code] : $current->available()->pluck('currency_code')->unique()->values()->all();
        $currency = in_array($data['currency'] ?? null, $codes, true) ? $data['currency'] : ($codes[0] ?? 'SAR');
        [$from, $to] = [$data['from'] ?? now()->startOfYear()->format('Y-m-d'), $data['to'] ?? now()->format('Y-m-d')];

        return view('sales.customer', [
            'customer' => $customer, 'from' => $from, 'to' => $to, 'currency' => $currency, 'branch' => $current->branch(),
            'currencies' => Currency::whereIn('code', $codes)->get(),
            'result' => $report->statement(Account::system('receivable'), $currency, $from, $to, ['customer', $customer->id]),
            'open' => SalesInvoice::with('branch')->where('customer_id', $customer->id)->whereRaw('total - returned - paid <> 0')->orderBy('due_date')->get(),
        ]);
    }

    public function create()
    {
        return view('sales.customer-form', ['customer' => new Customer(['is_active' => true, 'credit_days' => 0, 'price_type' => 'retail']), 'currencies' => Currency::all()]);
    }

    public function store(Request $request)
    {
        return $this->save($request, new Customer);
    }

    public function edit(Customer $customer)
    {
        return view('sales.customer-form', ['customer' => $customer, 'currencies' => Currency::all()]);
    }

    public function update(Request $request, Customer $customer)
    {
        return $this->save($request, $customer);
    }

    private function save(Request $request, Customer $customer)
    {
        // فئة السعر وحد الائتمان قرار من يملك صلاحية الائتمان، لا البائع
        if (! $request->user()->can('sales.credit')) {
            $request->merge(['price_type' => $customer->price_type ?? 'retail', 'credit_limit' => $customer->credit_limit, 'credit_currency' => $customer->credit_currency]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('customers')->ignore($customer)],
            'phone' => ['nullable', 'string', 'max:30'], 'tax_number' => ['nullable', 'string', 'max:30'], 'address' => ['nullable', 'string', 'max:255'],
            'credit_days' => ['nullable', 'integer', 'between:0,3650'], 'notes' => ['nullable', 'string', 'max:255'],
            'price_type' => ['required', Rule::in(array_keys(Customer::PRICE_TYPES))], 'credit_limit' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999'], 'credit_currency' => ['nullable', 'required_with:credit_limit', 'exists:currencies,code'],
        ]);
        $customer->fill(['credit_days' => $data['credit_days'] ?? 0, 'credit_currency' => isset($data['credit_limit']) ? $data['credit_currency'] : null, 'is_active' => $request->boolean('is_active')] + $data)->save();

        return redirect()->route('customers.show', $customer)->with('ok', __('حُفظ العميل :v1.', ['v1' => $customer->name]));
    }

    private function receivable()
    {
        return JournalLine::query()->join('journal_entries as e', 'e.id', '=', 'journal_lines.journal_entry_id')->join('branches as b', 'b.id', '=', 'journal_lines.branch_id')
            ->where('e.status', 'posted')->where('journal_lines.account_id', Account::system('receivable')->id);
    }
}
