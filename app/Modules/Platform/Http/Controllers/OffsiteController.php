<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Modules\Platform\Services\Offsite;
use App\Modules\Platform\Services\Transfer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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

    /** كل الشركات ومرفقاتها ومفتاح النظام في ملف واحد، لنقل النظام إلى استضافة أخرى. */
    public function export(Request $request, Transfer $transfer)
    {
        $d = $request->validate(['current_password' => ['required', 'current_password:platform'], 'file_password' => ['required', 'string', 'min:12', 'max:100', 'confirmed']]);
        set_time_limit(0);
        ini_set('memory_limit', '1024M');
        $path = tempnam(sys_get_temp_dir(), 'erp');
        try {
            $transfer->export($path, $d['file_password']);
        } catch (Throwable $e) {
            @unlink($path);
            throw $e;
        }
        Log::notice('Full transfer file downloaded', ['admin' => $request->user('platform')->id, 'ip' => $request->ip()]);

        return response()->download($path, 'erp-transfer-'.now()->format('Y-m-d-Hi').'.zip')->deleteFileAfterSend();
    }

    public function run()
    {
        abort_unless($this->offsite->ready(), 404);
        set_time_limit(600);

        return $this->offsite->run() ? back()->with('ok', __('حُفظت نسخة كل الشركات خارج الخادم.')) : back()->withErrors(['offsite' => __('لم تكتمل النسخة. السبب في السجل أدناه.')]);
    }
}
