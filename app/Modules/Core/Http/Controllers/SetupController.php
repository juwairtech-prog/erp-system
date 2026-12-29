<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Country;
use App\Modules\Core\Models\Currency;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** الإعداد الأول: الشركة والفرع الرئيسي ومدير النظام. تُغلق الشاشة نهائيًا بعد إنشاء أول مستخدم. */
class SetupController
{
    public function show()
    {
        if (User::query()->exists()) {
            return redirect()->route('login');
        }

        return view('auth.setup', ['countries' => Country::all(), 'currencies' => Currency::all(), 'needsKey' => ! app()->isLocal()]);
    }

    public function store(Request $request)
    {
        abort_if(User::query()->exists(), 404);

        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:150'],
            'business_type' => ['required', Rule::in(array_keys(config('erp.business_types')))],
            'reporting_currency' => ['required', 'exists:currencies,code'],
            'branch_name' => ['required', 'string', 'max:100'],
            'country_code' => ['required', 'exists:countries,code'],
            'name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'alpha_dash:ascii', 'max:50'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
            'setup_key' => app()->isLocal() ? ['nullable'] : ['required', 'string'],
        ]);

        if (! app()->isLocal() && (! config('erp.setup_key') || ! hash_equals((string) config('erp.setup_key'), $data['setup_key']))) {
            return back()->withErrors(['setup_key' => __('مفتاح الإعداد غير صحيح.')])->withInput($request->except('password', 'password_confirmation', 'setup_key'));
        }

        $user = DB::transaction(function () use ($data) {
            foreach (['company_name', 'business_type', 'reporting_currency'] as $key) {
                Setting::put($key, $data[$key]);
            }

            $country = Country::findOrFail($data['country_code']);
            $branch = Branch::create([
                'number' => 1, 'name' => $data['branch_name'], 'country_code' => $country->code,
                'currency_code' => $country->currency_code, 'tax_rate' => $country->default_tax_rate, 'is_active' => true,
            ]);

            $admin = (new Role)->forceFill(['name' => 'مدير النظام', 'is_system' => true]);
            $admin->save();
            Role::create(['name' => 'مدير فرع'])->syncPermissions(['branches.view', 'users.view', 'audit.view']);

            $user = User::create([
                'name' => $data['name'], 'username' => $data['username'], 'password' => $data['password'],
                'role_id' => $admin->id, 'all_branches' => true, 'is_active' => true, 'must_change_password' => false,
            ]);
            $user->branches()->sync([$branch->id]);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();
        AuditLogger::log('login', $user);

        return redirect()->route('home')->with('ok', __('اكتمل الإعداد. أضف الآن بقية الفروع والمستخدمين.'));
    }
}
