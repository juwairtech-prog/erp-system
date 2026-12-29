<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Models\Setting;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Services\Backup;
use App\Modules\Core\Services\BackupRunner;
use App\Modules\Core\Services\Storage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** النسخ: يدوي إلى الجهاز، وتلقائي إلى مجلد على الجهاز، وتلقائي إلى خادم تختاره الشركة. */
class BackupController
{
    public function show(BackupRunner $runner)
    {
        return view('backup', ['last' => Setting::get('last_backup_at'), 'targets' => $runner->targets(), 'target' => $runner->target(), 'keep' => (int) Setting::get('backup_keep', '14'), 'runs' => DB::table('backup_runs')->orderByDesc('id')->limit(20)->get()]);
    }

    /** النسخة تحوي كل بيانات الشركة، فتُطلب كلمة المرور قبل تنزيلها. */
    public function download(Request $request, Backup $backup)
    {
        $request->validate(['current_password' => ['required', 'current_password']]);

        return $this->file($backup);
    }

    public function update(Request $request, BackupRunner $runner)
    {
        $d = $request->validate(['target' => ['nullable', Rule::in(array_keys($runner->targets()))], 'keep' => ['required', 'integer', 'between:3,90']]);
        Setting::put('backup_target', $d['target'] ?? null);
        Setting::put('backup_keep', (string) $d['keep']);
        AuditLogger::log('settings_changed', null, ['new' => ['backup_target' => $d['target'] ?? null]]);

        return back()->with('ok', ($d['target'] ?? null) ? __('سيُنسخ النظام تلقائيًا كل ليلة. اضغط «انسخ الآن» للتجربة.') : __('أُوقف النسخ التلقائي إلى الخادم.'));
    }

    public function run(BackupRunner $runner)
    {
        if (! $runner->target()) {
            throw ValidationException::withMessages(['target' => __('اختر مكان النسخ أولًا.')]);
        }
        set_time_limit(600);
        if (! $runner->run()) {
            throw ValidationException::withMessages(['target' => __('لم تنجح النسخة. السبب في السجل أسفل الصفحة.')]);
        }
        AuditLogger::log('backup_created', null, []);

        return back()->with('ok', __('حُفظت النسخة وتأكد النظام من سلامتها.'));
    }

    public function stored(Request $request, Storage $storage, int $run)
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        $row = DB::table('backup_runs')->whereNull('error')->find($run) ?? abort(404);
        AuditLogger::log('backup_downloaded', null, []);

        return response()->streamDownload(fn () => print $storage->read($row->disk, $row->path), basename($row->path), ['Content-Type' => 'application/gzip']);
    }

    /** يربط هذا المتصفح: كلمة المرور مرة واحدة، ثم مفتاح يُحفظ في الجهاز وحده. */
    public function device(Request $request)
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        $key = Str::random(48);
        Setting::put('backup_device_key', hash('sha256', $key.$request->user()->id));
        AuditLogger::log('settings_changed', null, ['new' => ['backup_device' => __('جهاز جديد للنسخ التلقائي')]]);

        return response()->json(['key' => $key]);
    }

    public function deviceFile(Request $request, Backup $backup)
    {
        $key = $request->validate(['key' => ['required', 'string', 'size:48']])['key'];
        abort_unless(hash_equals((string) Setting::get('backup_device_key'), hash('sha256', $key.$request->user()->id)), 403);

        return $this->file($backup);
    }

    private function file(Backup $backup)
    {
        set_time_limit(600);
        $path = tempnam(sys_get_temp_dir(), 'erp');
        $backup->write($path);
        Setting::put('last_backup_at', now()->format('Y-m-d H:i'));
        AuditLogger::log('backup_downloaded', null, []);

        return response()->download($path, 'erp-backup-'.now()->format('Y-m-d-Hi').'.sql.gz')->deleteFileAfterSend();
    }
}
