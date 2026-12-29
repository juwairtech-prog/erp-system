<?php

namespace App\Modules\HR\Http\Controllers;

use App\Modules\Core\Models\Branch;
use App\Modules\HR\Models\Employee;
use App\Modules\HR\Models\PayrollLine;
use App\Modules\HR\Models\Shift;
use App\Modules\Purchasing\Http\PurchaseForm;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EmployeeController
{
    public function index(Request $request)
    {
        $f = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'left' => ['nullable', 'boolean']]);

        return view('hr.employees', ['employees' => Employee::with('branch')->unless($f['left'] ?? null, fn ($q) => $q->working())
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->whereLike('name', "%$v%")->orWhere('number', $v)->orWhereLike('job_title', "%$v%")->orWhereLike('department', "%$v%")))
            ->orderBy('number')->paginate(30)->withQueryString()]);
    }

    public function show(Request $request, Employee $employee)
    {
        return view('hr.employee', [
            'employee' => $employee->load('branch', 'user', 'shift'), 'leaves' => $employee->leaves()->latest('from_date')->limit(20)->get(),
            'advances' => $employee->advances()->latest('id')->limit(20)->get(),
            'slips' => $request->user()->can('hr.payroll') ? PayrollLine::with('payroll')->where('employee_id', $employee->id)->whereHas('payroll', fn ($q) => $q->where('status', '!=', 'draft'))->latest('id')->limit(12)->get() : null,
        ]);
    }

    public function create()
    {
        $branch = PurchaseForm::branch();

        return $this->form(new Employee(['branch_id' => $branch->id, 'number' => Employee::nextNumber(), 'hired_on' => now()->format('Y-m-d'), 'annual_leave' => 21, 'opening_leave' => 0]));
    }

    public function store(Request $request)
    {
        return $this->save($request, new Employee);
    }

    public function edit(Employee $employee)
    {
        return $this->form($employee);
    }

    public function update(Request $request, Employee $employee)
    {
        return $this->save($request, $employee);
    }

    private function form(Employee $employee)
    {
        return view('hr.employee-form', ['employee' => $employee, 'branches' => auth()->user()->accessibleBranches()->get(), 'shifts' => Shift::orderBy('id')->pluck('name', 'id')]);
    }

    private function save(Request $request, Employee $employee)
    {
        $money = ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999'];
        $percent = ['nullable', 'numeric', 'decimal:0,2', 'between:0,100'];
        $data = $request->validate([
            'branch_id' => ['required', Rule::in($request->user()->accessibleBranches()->pluck('id'))], 'number' => ['required', 'string', 'max:20', Rule::unique('employees')->ignore($employee)],
            'name' => ['required', 'string', 'max:100'], 'job_title' => ['nullable', 'string', 'max:80'], 'department' => ['nullable', 'string', 'max:80'], 'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email:rfc', 'max:150'], 'bank_name' => ['nullable', 'string', 'max:80'], 'bank_account' => ['nullable', 'string', 'regex:/^[A-Za-z0-9 -]{5,40}$/'], 'shift_id' => ['nullable', 'exists:shifts,id'], 'device_code' => ['nullable', 'string', 'regex:/^[\w-]{1,24}$/', Rule::unique('employees')->where('branch_id', $request->integer('branch_id'))->whereNull('left_on')->ignore($employee)],
            'nationality' => ['nullable', 'string', 'max:60'], 'id_number' => ['nullable', 'string', 'max:40'], 'hired_on' => ['required', 'date_format:Y-m-d'], 'left_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:hired_on'],
            'annual_leave' => ['required', 'numeric', 'decimal:0,1', 'between:0,365'], 'opening_leave' => ['nullable', 'numeric', 'decimal:0,1', 'between:-365,999'], 'notes' => ['nullable', 'string', 'max:255'],
        ] + ($request->user()->can('hr.payroll') ? ['basic' => $money, 'housing' => $money, 'transport' => $money, 'other' => $money, 'insurance_employee' => $percent, 'insurance_employer' => $percent] : []));
        foreach (array_intersect_key(array_fill_keys([...Employee::SALARY, 'opening_leave'], 0), $data) as $k => $zero) {
            $data[$k] ??= $zero;
        }
        if ($employee->exists && (int) $data['branch_id'] !== $employee->branch_id && $employee->advances()->withoutGlobalScopes()->where('status', 'posted')->whereColumn('repaid', '<', 'amount')->exists()) {
            throw ValidationException::withMessages(['branch_id' => __('على الموظف سلفة لم تُسدد في فرعه الحالي. سددها قبل نقله.')]);
        }
        $employee->fill($data)->save();

        return redirect()->route($employee->branch_id === app(\App\Modules\Core\Support\CurrentBranch::class)->id() || ! app(\App\Modules\Core\Support\CurrentBranch::class)->id() ? 'employees.show' : 'employees.index', $employee)
            ->with('ok', __('حُفظت بيانات الموظف :v1.', ['v1' => $employee->name]));
    }
}
