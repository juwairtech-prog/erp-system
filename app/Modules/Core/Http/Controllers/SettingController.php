<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Models\Currency;
use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\StoredFile;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Services\Storage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** هوية الشركة: تظهر في القائمة والفواتير والخطابات. */
class SettingController
{
    public function edit()
    {
        return view('settings', ['settings' => Setting::pluck('value', 'key'), 'currencies' => Currency::all()]);
    }

    public function update(Request $request, Storage $storage)
    {
        $image = ['nullable', 'file', 'mimes:png,jpg,jpeg', 'max:2048', 'dimensions:min_width=60,min_height=30,max_width=4000,max_height=4000'];
        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:150'], 'company_name_en' => ['nullable', 'string', 'max:150'],
            'business_type' => ['required', Rule::in(array_keys(config('erp.business_types')))],
            'reporting_currency' => ['required', 'exists:currencies,code'],
            'cr_number' => ['nullable', 'string', 'max:40'], 'company_tax_number' => ['nullable', 'string', 'max:40'], 'company_address' => ['nullable', 'string', 'max:200'], 'company_phone' => ['nullable', 'string', 'max:40'],
            'company_email' => ['nullable', 'email:rfc', 'max:150'], 'company_website' => ['nullable', 'string', 'max:150'], 'brand_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'], 'letter_footer' => ['nullable', 'string', 'max:200'],
            'logo' => $image, 'stamp' => $image,
        ]);
        foreach (['logo', 'stamp'] as $kind) {
            unset($data[$kind]);
            if ($request->hasFile($kind)) {
                $data["{$kind}_file"] = (string) $storage->upload($request->file($kind), $request->user()->id)->id;
            } elseif ($request->boolean("remove_$kind")) {
                $data["{$kind}_file"] = null;
            }
        }
        $old = Setting::whereIn('key', array_keys($data))->pluck('value', 'key')->all();
        $changed = array_filter($data, fn ($v, $k) => $v !== ($old[$k] ?? null), ARRAY_FILTER_USE_BOTH);

        if ($changed) {
            DB::transaction(function () use ($changed, $old) {
                foreach ($changed as $key => $value) {
                    Setting::put($key, $value);
                }
                AuditLogger::log('settings_changed', null, ['old' => array_intersect_key($old, $changed), 'new' => $changed]);
            });
            foreach (['logo_file', 'stamp_file'] as $key) {
                if (array_key_exists($key, $changed) && ($old[$key] ?? null) && ($file = StoredFile::find((int) $old[$key]))) {
                    $storage->forget($file);
                }
            }
        }

        return back()->with('ok', __('حُفظت الإعدادات.'));
    }

    /** الشعار لكل موظفي الشركة. الختم لمن يصدر الخطابات أو يعدل الهوية فقط. */
    public function image(Request $request, Storage $storage, string $kind)
    {
        abort_if($kind === 'stamp' && ! $request->user()->can('settings.manage') && ! $request->user()->can('letters.manage'), 403);

        return $storage->response(StoredFile::findOrFail((int) Setting::get("{$kind}_file")), true);
    }
}
