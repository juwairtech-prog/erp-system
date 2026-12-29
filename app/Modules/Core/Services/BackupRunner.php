<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** النسخ الاحتياطي اليومي إلى المكان الذي تختاره الشركة. */
class BackupRunner
{
    public function __construct(private Backup $backup, private Storage $storage) {}

    /** أماكن خارج قاعدة البيانات، لأن نسخة محفوظة داخلها تضيع معها. @return array<string, string> */
    public function targets(): array
    {
        return array_diff_key($this->storage->available(), ['database' => 1]);
    }

    public function target(): ?string
    {
        $t = Setting::get('backup_target');

        return $t && isset($this->targets()[$t]) ? $t : null;
    }

    public function run(): bool
    {
        $disk = $this->target() ?? throw new RuntimeException('No backup target');
        $path = 'backups/erp-backup-'.now()->format('Y-m-d-His').'.sql.gz';
        $temp = tempnam(sys_get_temp_dir(), 'erp');
        $row = ['disk' => $disk, 'path' => $path, 'created_at' => now()];
        try {
            $this->backup->write($temp);
            $size = filesize($temp);
            $this->storage->write($disk, $path, file_get_contents($temp));
            // لا تُعد النسخة ناجحة حتى تُقرأ من مكانها كما كُتبت
            if (hash('sha256', $this->storage->read($disk, $path)) !== hash_file('sha256', $temp)) {
                throw new RuntimeException('Stored copy does not match');
            }
            DB::table('backup_runs')->insert($row + ['size' => $size]);
            Setting::put('last_backup_at', now()->format('Y-m-d H:i'));
            $this->prune();

            return true;
        } catch (Throwable $e) {
            report($e);
            DB::table('backup_runs')->insert($row + ['error' => Str::limit($e->getMessage(), 280)]);

            return false;
        } finally {
            @unlink($temp);
        }
    }

    /** تبقى آخر النسخ الناجحة بالعدد الذي حددته الشركة. */
    private function prune(): void
    {
        $keep = max(3, (int) Setting::get('backup_keep', '14'));
        $good = DB::table('backup_runs')->whereNull('error')->orderByDesc('id')->get();
        foreach ($good->skip($keep) as $old) {
            rescue(fn () => $this->storage->delete($old->disk, $old->path));
            DB::table('backup_runs')->where('id', $old->id)->delete();
        }
        DB::table('backup_runs')->whereNotNull('error')->where('created_at', '<', now()->subDays(60))->delete();
    }
}
