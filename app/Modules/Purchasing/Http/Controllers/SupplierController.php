<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\JournalLine;
use App\Modules\Accounting\Services\LedgerReport;
use App\Modules\Core\Support\CurrentBranch;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupplierController
{
    public function index(Request $request)
    {
        $q = $request->string('q')->trim()->limit(100, '')->value();
        $suppliers = Supplier::query()->when($q, fn ($b) => $b->where(fn ($w) => $w->whereLike('name', "%$q%")->orWhereLike('phone', "%$q%")->orWhere('tax_number', $q)))->orderBy('name')->paginate(30)->withQueryString();

        return view('purchasing.suppliers', [
            'suppliers' => $suppliers,
            'balances' => $this->payable()->where('party_type', 'supplier')->whereIn('party_id', $suppliers->modelKeys())->groupBy('party_id', 'b.currency_code')
                ->selectRaw('party_id, b.currency_code, SUM(journal_lines.credit - journal_lines.debit) as balance')->toBase()->get()->groupBy('party_id'),
            'loose' => $this->payable()->whereNull('party_id')->groupBy('b.currency_code')->selectRaw('b.currency_code, SUM(journal_lines.credit - journal_lines.debit) as balance')->toBase()->get()->filter(fn ($r) => abs($r->balance) >= 0.005),
        ]);
    }

    public function show(Request $request, Supplier $supplier, LedgerReport $report, CurrentBranch $current)
    {
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'], 'currency' => ['nullable', 'exists:currencies,code']]);
        $codes = $current->branch() ? [$current->branch()->currency_code] : $current->available()->pluck('currency_code')->unique()->values()->all();
        $currency = in_array($data['currency'] ?? null, $codes, true) ? $data['currency'] : ($codes[0] ?? 'SAR');
        [$from, $to] = [$data['from'] ?? now()->startOfYear()->format('Y-m-d'), $data['to'] ?? now()->format('Y-m-d')];

        return view('purchasing.supplier', [
            'supplier' => $supplier, 'from' => $from, 'to' => $to, 'currency' => $currency, 'branch' => $current->branch(),
            'currencies' => \App\Modules\Core\Models\Currency::whereIn('code', $codes)->get(),
            'result' => $report->statement(Account::system('payable'), $currency, $from, $to, ['supplier', $supplier->id]),
            'open' => PurchaseInvoice::with('branch')->where('supplier_id', $supplier->id)->whereRaw('total - returned - paid <> 0')->orderBy('due_date')->get(),
        ]);
    }

    public function create()
    {
        return view('purchasing.supplier-form', ['supplier' => new Supplier(['is_active' => true, 'credit_days' => 0])]);
    }

    public function store(Request $request)
    {
        return $this->save($request, new Supplier);
    }

    public function edit(Supplier $supplier)
    {
        return view('purchasing.supplier-form', ['supplier' => $supplier]);
    }

    public function update(Request $request, Supplier $supplier)
    {
        return $this->save($request, $supplier);
    }

    private function save(Request $request, Supplier $supplier)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('suppliers')->ignore($supplier)],
            'phone' => ['nullable', 'string', 'max:30'], 'tax_number' => ['nullable', 'string', 'max:30'], 'address' => ['nullable', 'string', 'max:255'],
            'credit_days' => ['nullable', 'integer', 'between:0,3650'], 'notes' => ['nullable', 'string', 'max:255'],
        ]);
        $supplier->fill(['credit_days' => $data['credit_days'] ?? 0, 'is_active' => $request->boolean('is_active')] + $data)->save();

        return redirect()->route('suppliers.show', $supplier)->with('ok', __('حُفظ المورد :v1.', ['v1' => $supplier->name]));
    }

    private function payable()
    {
        return JournalLine::query()->join('journal_entries as e', 'e.id', '=', 'journal_lines.journal_entry_id')->join('branches as b', 'b.id', '=', 'journal_lines.branch_id')
            ->where('e.status', 'posted')->where('journal_lines.account_id', Account::system('payable')->id);
    }
}
