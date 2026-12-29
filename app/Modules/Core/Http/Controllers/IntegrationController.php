<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\StoredFile;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Services\Mailer;
use App\Modules\Core\Services\Storage;
use App\Modules\Core\Support\SafeUrl;
use App\Modules\Core\Support\Secret;
use App\Modules\Office\Services\Assistant;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/** ربط النظام بغيره: البريد، ومكان التخزين، والمساعد الذكي. */
class IntegrationController
{
    private const SECRETS = ['mail_secret', 'webdav_password', 's3_secret', 'assistant_key'];

    public function edit(Storage $storage, Assistant $assistant)
    {
        return view('integrations', [
            's' => Setting::pluck('value', 'key'), 'disks' => $storage->available(), 'disk' => $storage->current(), 'engines' => $assistant->engines(), 'engine' => $assistant->engine(),
            'saved' => array_map(fn ($k) => filled(Secret::get($k)), array_combine(self::SECRETS, self::SECRETS)), 'elsewhere' => StoredFile::where('disk', '!=', $storage->current())->count(),
        ]);
    }

    public function update(Request $request, Storage $storage, Assistant $assistant, string $part)
    {
        $text = ['nullable', 'string', 'max:200'];
        $url = ['nullable', 'url:https'.(config('erp.allow_private_hosts') ? ',http' : ''), 'max:200'];
        $data = $request->validate(match ($part) {
            'mail' => ['mail_driver' => ['required', Rule::in(array_keys(Mailer::DRIVERS))], 'mail_from' => ['required_unless:mail_driver,off', 'nullable', 'email:rfc', 'max:150'], 'mail_from_name' => $text, 'mail_host' => ['required_if:mail_driver,smtp', 'nullable', 'string', 'regex:/^[A-Za-z0-9.-]+$/', 'max:150'],
                'mail_port' => ['nullable', Rule::in(['465', '587', '2525', '25'])], 'mail_username' => $text, 'mail_secret' => ['nullable', 'string', 'max:300']],
            'storage' => ['storage_disk' => ['required', Rule::in(array_keys($storage->available()))], 'webdav_url' => ['required_if:storage_disk,webdav', ...$url], 'webdav_user' => $text, 'webdav_password' => ['nullable', 'string', 'max:300'],
                's3_endpoint' => ['required_if:storage_disk,s3', ...$url], 's3_region' => $text, 's3_bucket' => ['required_if:storage_disk,s3', 'nullable', 'string', 'max:63', 'regex:/^[a-z0-9.-]+$/'], 's3_key' => $text, 's3_secret' => ['nullable', 'string', 'max:300']],
            'assistant' => ['assistant_engine' => ['required', Rule::in(array_keys($assistant->engines()))], 'assistant_model' => ['required_if:assistant_engine,device', 'nullable', Rule::in(array_keys(Assistant::DEVICE_MODELS))],
                'assistant_url' => ['required_if:assistant_engine,server', ...$url], 'assistant_server_model' => ['required_if:assistant_engine,server', 'nullable', 'string', 'max:100'], 'assistant_key' => ['nullable', 'string', 'max:300']],
        });
        foreach (['mail_host' => $data['mail_host'] ?? null, 'webdav_url' => $data['webdav_url'] ?? null, 's3_endpoint' => $data['s3_endpoint'] ?? null, 'assistant_url' => $data['assistant_url'] ?? null] as $field => $value) {
            filled($value) && SafeUrl::check(str_contains($value, '://') ? (string) parse_url($value, PHP_URL_HOST) : $value, $field);
        }
        // عنوان مكان فيه ملفات لا يتغير، وإلا ضاع الوصول إليها
        foreach (['webdav' => ['webdav_url'], 's3' => ['s3_endpoint', 's3_bucket']] as $disk => $keys) {
            foreach ($keys as $key) {
                if (array_key_exists($key, $data) && $data[$key] !== Setting::get($key) && StoredFile::where('disk', $disk)->exists()) {
                    throw ValidationException::withMessages([$key => __('في هذا المكان ملفات محفوظة. انقلها إلى مكان آخر أولًا ثم غيّر العنوان.')]);
                }
            }
        }
        foreach ($data as $key => $value) {
            if (in_array($key, self::SECRETS, true)) {
                // الخانة الفارغة تُبقي السر المحفوظ
                filled($value) && Secret::put($key, $value);
            } else {
                Setting::put($key, $value);
            }
        }
        AuditLogger::log('settings_changed', null, ['new' => array_diff_key($data, array_flip(self::SECRETS))]);

        return back()->with('ok', __('حُفظت الإعدادات. جرّب الاتصال الآن.'))->withFragment($part);
    }

    public function test(Request $request, Storage $storage, Mailer $mailer, Assistant $assistant, string $part)
    {
        try {
            $ok = match ($part) {
                'mail' => $mailer->send($request->validate(['to' => ['required', 'email:rfc', 'max:150']])['to'], __('رسالة تجربة'), __('وصلت هذه الرسالة، إذن إعداد البريد صحيح.'), [], $request->user()->id),
                'storage' => $storage->test($storage->current()) ?? true,
                'assistant' => filled($assistant->complete([['role' => 'user', 'content' => 'قل: جاهز']])),
            };
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw ValidationException::withMessages([$part => __('لم ينجح الاتصال: :v1', ['v1' => Str::limit($e->getMessage(), 150)])]);
        }
        if (! $ok) {
            throw ValidationException::withMessages([$part => __('لم ينجح الاتصال: :v1', ['v1' => $part === 'mail' ? (string) \Illuminate\Support\Facades\DB::table('outgoing_emails')->latest('id')->value('error') : ''])]);
        }

        return back()->with('ok', $part === 'mail' ? __('أُرسلت رسالة التجربة. تأكد من وصولها.') : __('الاتصال يعمل.'))->withFragment($part);
    }

    public function move(Storage $storage)
    {
        set_time_limit(600);
        try {
            $count = $storage->moveAll();
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['storage' => __('توقف النقل بسبب خطأ في الاتصال. الملفات التي لم تُنقل باقية في مكانها.')]);
        }

        return back()->with('ok', __('نُقل :v1 ملف إلى المكان الحالي.', ['v1' => $count]));
    }
}
