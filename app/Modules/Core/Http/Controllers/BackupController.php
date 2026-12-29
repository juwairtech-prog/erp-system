<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Models\Setting;
use App\Modules\Core\Services\AuditLogger;
use App\Modules\Core\Services\Backup;
use Illuminate\Http\Request;

class BackupController
{
    public function show()
    {
        return view('backup', ['last' => Setting::get('last_backup_at')]);
    }

    /** النسخة تحوي كل بيانات الشركة، فتُطلب كلمة المرور قبل تنزيلها. */
    public function download(Request $request, Backup $backup)
    {
        $request->validate(['current_password' => ['required', 'current_password']]);
        set_time_limit(600);
        $path = tempnam(sys_get_temp_dir(), 'erp');
        $backup->write($path);
        Setting::put('last_backup_at', now()->format('Y-m-d H:i'));
        AuditLogger::log('backup_downloaded', null, []);

        return response()->download($path, 'erp-backup-'.now()->format('Y-m-d-Hi').'.sql.gz')->deleteFileAfterSend();
    }
}
