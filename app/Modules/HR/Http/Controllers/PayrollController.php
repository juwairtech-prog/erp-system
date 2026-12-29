<?php

namespace App\Modules\HR\Http\Controllers;

use App\Modules\Accounting\Models\Account;
use App\Modules\HR\Models\Payroll;
use App\Modules\HR\Models\PayrollLine;
use App\Modules\HR\Services\PayrollService;
use App\Modules\Purchasing\Http\PurchaseForm;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PayrollController
{
    public function __construct(private PayrollService $service) {}

    public function index()
    {
        return view('hr.payrolls', ['docs' => Payroll::with('branch')->withCount('lines')->latest('month')->latest('id')->paginate(25)]);
    }

    public function store(Request $request)
    {
        $branch = PurchaseForm::branch();
        $month = $request->validate(['month' => ['required', 'date_format:Y-m', 'before_or_equal:'.now()->format('Y-m')]])['month'];
        $payroll = $this->service->prepare($request->user(), $branch, $month.'-01');

        return redirect()->route('payrolls.show', $payroll)->with('ok', __('أُعد المسير. راجع المكافآت والخصومات ثم رحّله.'));
    }

    public function show(Payroll $payroll)
    {
        return view('hr.payroll', ['doc' => $payroll->load('branch', 'lines.employee', 'entry', 'payment'), 'accounts' => Account::cash()->orderBy('code')->get(),
            'date' => min($payroll->month->endOfMonth()->format('Y-m-d'), now()->format('Y-m-d'))]);
    }

    public function update(Request $request, Payroll $payroll)
    {
        $money = ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999'];
        $rows = $request->validate(['rows' => ['required', 'array', 'max:1000'], 'rows.*.bonus' => $money, 'rows.*.deduction' => $money, 'rows.*.advance' => $money])['rows'];
        $this->service->edit($payroll, $rows);

        return back()->with('ok', __('حُفظت التعديلات.'));
    }

    public function refresh(Payroll $payroll)
    {
        $this->service->refresh($payroll);

        return back()->with('ok', __('أُعيد الحساب من بيانات الموظفين والحضور.'));
    }

    public function post(Request $request, Payroll $payroll)
    {
        $this->service->post($request->user(), $payroll, $request->validate(['date' => PurchaseForm::DATE])['date']);

        return back()->with('ok', __('رُحّل المسير إلى الحسابات. بقي صرفه.'));
    }

    public function pay(Request $request, Payroll $payroll)
    {
        $d = $request->validate(['date' => PurchaseForm::DATE, 'account_id' => ['required', Rule::in(Account::cash()->pluck('id'))]]);
        $this->service->pay($request->user(), $payroll, $d['date'], (int) $d['account_id']);

        return back()->with('ok', __('سُجل صرف الرواتب.'));
    }

    public function undo(Request $request, Payroll $payroll)
    {
        $this->service->undo($request->user(), $payroll, $request->validate(['date' => PurchaseForm::DATE])['date']);

        return back()->with('ok', __('أُلغيت آخر خطوة بقيد عكسي.'));
    }

    public function destroy(Payroll $payroll)
    {
        $this->service->delete($payroll);

        return redirect()->route('payrolls.index')->with('ok', __('حُذفت المسودة.'));
    }

    public function slip(PayrollLine $line)
    {
        // نطاق الفرع يطبق على المسير، فلا تُفتح قسيمة فرع آخر
        $payroll = Payroll::with('branch')->findOrFail($line->payroll_id);

        return view('hr.slip', ['line' => $line->load('employee'), 'payroll' => $payroll]);
    }
}
