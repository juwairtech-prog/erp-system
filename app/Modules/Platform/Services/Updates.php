<?php

namespace App\Modules\Platform\Services;

use App\Modules\Core\Services\Backup;
use App\Modules\Core\Support\SafeUrl;
use App\Modules\Platform\Models\Company;
use App\Modules\Platform\Support\Changelog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * التحديث على خادم الشركة نفسها. النظام داخل الحاوية يكتب طلب التحديث فقط،
 * وبرنامج deploy/updater.sh على الخادم ينسخ ويحدّث ويفحص، ويرجع إلى الإصدار السابق إن فشل.
 */
class Updates
{
    public function __construct(private Tenancy $tenancy, private Backup $backup) {}

    public function selfHosted(): bool
    {
        return (bool) config('erp.update_dir');
    }

    /** آخر إصدار نشره المزود بعد تجربته. @return array{version: string, date: string, notes: list<string>} */
    public function latest(): array
    {
        $url = (string) config('erp.update_url');
        try {
            $r = Http::withOptions(SafeUrl::options($url))->timeout(15)->acceptJson()->get($url);
            $v = $r->json();
            if (! $r->successful() || ! is_array($v) || ! self::valid($v['version'] ?? null)) {
                throw new \RuntimeException('Bad answer');
            }

            return ['version' => $v['version'], 'date' => mb_substr((string) ($v['date'] ?? ''), 0, 10), 'notes' => array_map(fn ($n) => mb_substr((string) $n, 0, 300), array_slice((array) ($v['notes'] ?? []), 0, 20))];
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['update' => __('تعذر الاتصال بخادم التحديثات. تحقق من الإنترنت ثم أعد المحاولة.')]);
        }
    }

    public function request(string $by): string
    {
        $latest = $this->latest()['version'];
        if (version_compare($latest, Changelog::current(), '<=')) {
            throw ValidationException::withMessages(['update' => __('نظامك على آخر إصدار.')]);
        }
        if ($this->busy()) {
            throw ValidationException::withMessages(['update' => __('يوجد تحديث يعمل الآن.')]);
        }
        $file = config('erp.update_dir').'/request';
        if (@file_put_contents("$file.part", $latest) === false || ! rename("$file.part", $file)) {
            throw ValidationException::withMessages(['update' => __('مجلد التحديث غير متاح. راجع تركيب النظام على الخادم.')]);
        }
        DB::connection('platform')->table('platform_settings')->updateOrInsert(['key' => 'update_by'], ['value' => $by.' '.now()->format('Y-m-d H:i')]);

        return $latest;
    }

    public function busy(): bool
    {
        $dir = config('erp.update_dir');
        clearstatcache();

        // حالة «يعمل» أقدم من ساعة تعني أن الخادم انقطع أثناءه
        return file_exists("$dir/request") || (($this->status()['state'] ?? null) === 'running' && filemtime("$dir/status.json") > time() - 3600);
    }

    /** @return array{state?: string, version?: string, at?: string, step?: string} يكتبها برنامج الخادم */
    public function status(): array
    {
        $raw = @file_get_contents(config('erp.update_dir').'/status.json');

        return is_array($s = json_decode($raw ?: '', true)) ? $s : [];
    }

    public static function valid(mixed $version): bool
    {
        return is_string($version) && preg_match('/^\d{1,4}\.\d{1,4}\.\d{1,4}$/', $version) === 1;
    }

    /** قبل تعديل الجداول بإصدار جديد: نسخة من كل القواعد على قرص الخادم، وتبقى آخر ثلاث. */
    public function snapshot(): ?string
    {
        $root = config('erp.files_path');
        $settings = fn () => DB::connection('platform')->table('platform_settings');
        if (! $root || ! rescue(fn () => Schema::connection('platform')->hasTable('platform_settings'), false, false) || $settings()->where('key', 'version')->value('value') === Changelog::current()) {
            return null;
        }
        $dir = rtrim($root, '/').'/before-update/'.now()->format('Ymd-His').'-'.Changelog::current();
        mkdir($dir, 0770, true);
        $this->platformBackup("$dir/platform.sql.gz");
        foreach (Company::where('is_ready', true)->orderBy('id')->get() as $c) {
            $this->tenancy->run($c, fn () => $this->backup->write("$dir/$c->code.sql.gz"));
        }
        foreach (array_slice(array_reverse(glob(dirname($dir).'/*', GLOB_ONLYDIR)), 3) as $old) {
            array_map('unlink', glob("$old/*"));
            rmdir($old);
        }

        return $dir;
    }

    public function platformBackup(string $path): void
    {
        $before = DB::getDefaultConnection();
        try {
            DB::setDefaultConnection('platform');
            $this->backup->write($path);
        } finally {
            DB::setDefaultConnection($before);
        }
    }

    public function record(): void
    {
        DB::connection('platform')->table('platform_settings')->updateOrInsert(['key' => 'version'], ['value' => Changelog::current()]);
    }
}
