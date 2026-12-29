<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Modules\Platform\Services\Offsite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Throwable;

class OffsiteController
{
    public function __construct(private Offsite $offsite) {}

    public function show()
    {
        return view('platform.offsite', ['s' => $this->offsite->config(), 'ready' => $this->offsite->ready(), 'runs' => DB::connection('platform')->table('offsite_runs')->latest('id')->limit(15)->get(), 'files' => DB::connection('platform')->table('offsite_files')->count()]);
    }

    public function update(Request $request)
    {
        $old = $this->offsite->config();
        $kept = fn (string $k) => filled($old[$k]) ? 'nullable' : 'required';
        $d = $request->validate(['disk' => ['required', Rule::in(['off', 'webdav', 's3'])]] + match ($request->input('disk')) {
            'webdav' => ['webdav_url' => ['required', 'url:https,http', 'max:250'], 'webdav_user' => ['nullable', 'string', 'max:150'], 'webdav_password' => ['nullable', 'string', 'max:200']],
            's3' => ['s3_endpoint' => ['required', 'url:https,http', 'max:250'], 's3_bucket' => ['required', 'string', 'max:100'], 's3_region' => ['nullable', 'string', 'max:50'], 's3_key' => ['required', 'string', 'max:200'], 's3_secret' => [$kept('s3_secret'), 'string', 'max:300']],
            default => [],
        } + ($request->input('disk') === 'off' ? [] : ['keep' => ['required', 'integer', 'between:3,90'], 'password' => [$kept('password'), 'string', 'min:12', 'max:200', 'confirmed']]));
        // الأسرار الفارغة تعني إبقاء المحفوظ
        $this->offsite->save(array_filter($d, fn ($v, $k) => filled($v) || ! in_array($k, Offsite::SECRETS, true), ARRAY_FILTER_USE_BOTH));

        return back()->with('ok', __('حُفظ إعداد النسخ الخارجي.'));
    }

    public function test()
    {
        try {
            $this->offsite->test();
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['offsite' => __('لم تنجح التجربة. راجع العنوان وبيانات الدخول.').' ('.mb_substr($e->getMessage(), 0, 120).')']);
        }

        return back()->with('ok', __('نجح الاتصال: كُتب ملف تجربة وقُرئ وحُذف.'));
    }

    public function run()
    {
        abort_unless($this->offsite->ready(), 404);
        set_time_limit(600);

        return $this->offsite->run() ? back()->with('ok', __('حُفظت نسخة كل الشركات خارج الخادم.')) : back()->withErrors(['offsite' => __('لم تكتمل النسخة. السبب في السجل أدناه.')]);
    }
}
