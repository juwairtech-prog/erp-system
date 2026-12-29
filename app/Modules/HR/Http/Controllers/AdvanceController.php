<?php

namespace App\Modules\HR\Http\Controllers;

use App\Modules\Accounting\Models\Account;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\SalaryAdvance;
use App\Modules\HR\Services\PayrollService;
use App\Modules\Purchasing\Http\PurchaseForm;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdvanceController
{
    private const MONEY = ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999999'];

    public function __construct(private PayrollService $service) {}

    public function index(Request $request)
    {
        return view('hr.advances', [
            'docs' => SalaryAdvance::with('employee', 'branch')->when($request->boolean('open'), fn ($q) => $q->where('status', 'posted')->whereColumn('repaid', '<', 'amount'))->latest('id')->paginate(25)->withQueryString(),
            'employees' => Employee::working()->orderBy('name')->get(), 'accounts' => Account::cash()->orderBy('code')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['employee_id' => ['required', 'integer'], 'date' => PurchaseForm::DATE, 'amount' => self::MONEY, 'monthly' => [...self::MONEY, 'lte:amount'], 'account_id' => $this->account(), 'notes' => ['nullable', 'string', 'max:255']]);
        $employee = Employee::with('branch')->findOrFail($data['employee_id']);
        $doc = $this->service->advance($request->user(), $employee, $data);

        return redirect()->route('advances.show', $doc)->with('ok', __('صُرفت السلفة :v1.', ['v1' => $doc->number]));
    }

    public function show(SalaryAdvance $advance)
    {
        return view('hr.advance', ['doc' => $advance->load('employee', 'branch', 'account', 'entry', 'repayments'), 'accounts' => Account::cash()->orderBy('code')->get()]);
    }

    public function repay(Request $request, SalaryAdvance $advance)
    {
        $d = $request->validate(['date' => PurchaseForm::DATE, 'amount' => self::MONEY, 'account_id' => $this->account()]);
        $this->service->repay($request->user(), $advance, $d['date'], $d['amount'], (int) $d['account_id']);

        return back()->with('ok', __('سُجل السداد.'));
    }

    public function cancel(Request $request, SalaryAdvance $advance)
    {
        $this->service->cancelAdvance($request->user(), $advance, $request->validate(['date' => PurchaseForm::DATE])['date']);

        return back()->with('ok', __('أُلغيت السلفة :v1.', ['v1' => $advance->number]));
    }

    private function account(): array
    {
        // السلفة لا تُصرف من حساب السلف نفسه
        return ['required', Rule::in(Account::cash()->where(fn ($q) => $q->whereNull('system_key')->orWhere('system_key', '!=', 'employee_advances'))->pluck('id'))];
    }
}
