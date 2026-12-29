<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Models\Currency;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SettingController
{
    public function edit()
    {
        return view('settings', ['settings' => Setting::pluck('value', 'key'), 'currencies' => Currency::all()]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:150'],
            'business_type' => ['required', Rule::in(array_keys(config('erp.business_types')))],
            'reporting_currency' => ['required', 'exists:currencies,code'],
        ]);
        $old = Setting::whereIn('key', array_keys($data))->pluck('value', 'key')->all();
        $changed = array_diff_assoc($data, $old);

        if ($changed) {
            DB::transaction(function () use ($changed, $old) {
                foreach ($changed as $key => $value) {
                    Setting::put($key, $value);
                }
                AuditLogger::log('settings_changed', null, ['old' => array_intersect_key($old, $changed), 'new' => $changed]);
            });
        }

        return back()->with('ok', __('حُفظت الإعدادات.'));
    }
}
