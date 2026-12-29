<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Country;
use App\Modules\Core\Models\Currency;
use App\Modules\Platform\Services\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BranchController
{
    public function index(Request $request)
    {
        $user = $request->user();
        $branches = $user->all_branches ? Branch::query()->orderBy('number') : $user->accessibleBranches();

        return view('branches.index', ['branches' => $branches->with('country', 'currency')->get()]);
    }

    public function create()
    {
        $country = Country::findOrFail('SA');

        return $this->form(new Branch([
            'number' => (int) Branch::max('number') + 1, 'country_code' => $country->code, 'currency_code' => $country->currency_code,
            'tax_rate' => $country->default_tax_rate, 'is_active' => true,
        ]));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        app(Tenancy::class)->ensureRoom('max_branches', Branch::where('is_active', true)->count() + (int) $data['is_active']);
        $branch = Branch::create($data);

        return redirect()->route('branches.index')->with('ok', __('أُضيف فرع :v1.', ['v1' => $branch->name]));
    }

    public function edit(Branch $branch)
    {
        return $this->form($branch);
    }

    public function update(Request $request, Branch $branch)
    {
        $data = $this->validated($request, $branch);

        if (! $data['is_active'] && ! Branch::whereKeyNot($branch->id)->where('is_active', true)->exists()) {
            return back()->withErrors(['is_active' => __('لا يمكن إيقاف آخر فرع نشط.')])->withInput();
        }

        // تغيير العملة أو الرقم بعد تسجيل القيود يفسد الأرصدة وترقيم المستندات.
        $changed = (int) $data['number'] !== $branch->number || $data['currency_code'] !== $branch->currency_code;
        if ($changed && DB::table('journal_entries')->where('branch_id', $branch->id)->exists()) {
            return back()->withErrors(['currency_code' => __('على هذا الفرع قيود، فلا يمكن تغيير رقمه أو عملته.')])->withInput();
        }

        if ($data['is_active'] && ! $branch->is_active) {
            app(Tenancy::class)->ensureRoom('max_branches', Branch::where('is_active', true)->count() + 1);
        }
        $branch->update($data);

        return redirect()->route('branches.index')->with('ok', __('حُفظت بيانات فرع :v1.', ['v1' => $branch->name]));
    }

    public function switch(Request $request)
    {
        $id = $request->integer('branch_id') ?: null;
        abort_if($id && ! $request->user()->accessibleBranches()->whereKey($id)->exists(), 403);
        $request->session()->put('branch_id', $id);

        return back();
    }

    private function form(Branch $branch)
    {
        return view('branches.form', ['branch' => $branch, 'countries' => Country::all(), 'currencies' => Currency::all()]);
    }

    private function validated(Request $request, ?Branch $branch = null): array
    {
        return $request->validate([
            'number' => ['required', 'integer', 'between:1,999', Rule::unique('branches')->ignore($branch)],
            'name' => ['required', 'string', 'max:100'],
            'country_code' => ['required', 'exists:countries,code'],
            'currency_code' => ['required', 'exists:currencies,code'],
            'tax_rate' => [$branch ? 'exclude' : 'required', 'numeric', 'between:0,100', 'decimal:0,2'],
            'tax_number' => ['nullable', 'string', 'max:30'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
        ]) + ['is_active' => $request->boolean('is_active')];
    }
}
