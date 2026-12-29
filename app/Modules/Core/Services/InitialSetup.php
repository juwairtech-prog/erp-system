<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Country;
use App\Modules\Core\Models\Role;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\User;
use App\Modules\Core\Support\DefaultRoles;
use Illuminate\Support\Facades\DB;

/** البيانات الأولى لأي شركة: إعداداتها وفرعها الأول والأدوار ومدير النظام. */
class InitialSetup
{
    public function run(array $data, bool $mustChangePassword = false): User
    {
        return DB::transaction(function () use ($data, $mustChangePassword) {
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
            DefaultRoles::install();
            $user = User::create([
                'name' => $data['name'], 'username' => $data['username'], 'password' => $data['password'],
                'role_id' => $admin->id, 'all_branches' => true, 'is_active' => true, 'must_change_password' => $mustChangePassword,
            ]);
            $user->branches()->sync([$branch->id]);

            return $user;
        });
    }
}
