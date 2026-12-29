<?php

namespace App\Modules\Platform\Services;

use App\Modules\Core\Services\Backup;
use App\Modules\Core\Services\Storage;
use App\Modules\Platform\Models\Company;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * نسخة المزود لكل الشركات خارج الخادم. تُشفّر بكلمة مرور يحفظها المزود عنده،
 * فتُفتح ولو ضاع الخادم ومفاتيحه، ولا يقرؤها صاحب مكان التخزين.
 */
class Offsite
{
    public const FIELDS = ['disk', 'webdav_url', 'webdav_user', 'webdav_password', 's3_endpoint', 's3_bucket', 's3_region', 's3_key', 's3_secret', 'password', 'keep'];
    public const SECRETS = ['webdav_password', 's3_secret', 'password'];

    private const ROUNDS = 200000;

    public function __construct(private Tenancy $tenancy, private Backup $backup, private Storage $storage, private Updates $updates) {}

    /** @return array<string, ?string> */
    public function config(): array
    {
        $rows = DB::connection('platform')->table('platform_settings')->where('key', 'like', 'offsite\_%')->pluck('value', 'key');

        return collect(self::FIELDS)->mapWithKeys(function ($k) use ($rows) {
            $v = $rows["offsite_$k"] ?? null;

            return [$k => $v !== null && in_array($k, self::SECRETS, true) ? rescue(fn () => Crypt::decryptString($v), null, false) : $v];
        })->all();
    }

    public function save(array $values): void
    {
        foreach ($values as $k => $v) {
            DB::connection('platform')->table('platform_settings')->updateOrInsert(['key' => "offsite_$k"], ['value' => $v !== null && in_array($k, self::SECRETS, true) ? Crypt::encryptString($v) : $v]);
        }
    }

    public function ready(): bool
    {
        $c = $this->config();

        return in_array($c['disk'], ['webdav', 's3'], true) && filled($c['password']);
    }

    public function test(): void
    {
        $this->disk()->test($this->config()['disk']);
    }

    /** نسخة كل القواعد، ثم المرفقات الجديدة. خطأ شركة لا يوقف غيرها. */
    public function run(): bool
    {
        if (! $this->ready()) {
            throw new RuntimeException('Off-site backup is not set up');
        }
        ini_set('memory_limit', '1024M');
        $config = $this->config();
        $stamp = now()->format('Y-m-d-His');
        $jobs = ['platform' => fn ($file) => $this->updates->platformBackup($file)];
        foreach (Company::where('is_ready', true)->orderBy('id')->get() as $c) {
            $jobs[$c->code] = fn ($file) => $this->tenancy->run($c, fn () => $this->backup->write($file));
        }
        $paths = $errors = [];
        $size = 0;
        foreach ($jobs as $name => $write) {
            $temp = tempnam(sys_get_temp_dir(), 'off');
            try {
                $write($temp);
                $path = "offsite/$stamp/$name.sql.gz.enc";
                $size += $this->put($config, $path, file_get_contents($temp));
                $paths[] = $path;
            } catch (Throwable $e) {
                report($e);
                $errors[] = $name.': '.$e->getMessage();
            } finally {
                @unlink($temp);
            }
        }
        try {
            $this->files($config);
        } catch (Throwable $e) {
            report($e);
            $errors[] = 'files: '.$e->getMessage();
        }
        DB::connection('platform')->table('offsite_runs')->insert(['paths' => json_encode($paths), 'size' => $size, 'error' => $errors ? Str::limit(implode(' | ', $errors), 280) : null]);
        $errors || $this->prune($config);

        return ! $errors;
    }

    /** مرفقات مجلد الخادم الجديدة فقط. النسخ الأخرى المحفوظة فيه لا تُرفع. */
    private function files(array $config, int $limit = 2000): void
    {
        $root = rtrim((string) config('erp.files_path'), '/');
        if ($root === '' || ! is_dir($root)) {
            return;
        }
        $known = DB::connection('platform')->table('offsite_files')->pluck('path')->flip();
        foreach (glob("$root/company-*/files/*/*") as $full) {
            $path = substr($full, strlen($root) + 1);
            if ($known->has($path) || str_ends_with($full, '.part') || ! is_file($full)) {
                continue;
            }
            $this->put($config, "offsite-files/$path.enc", file_get_contents($full));
            DB::connection('platform')->table('offsite_files')->insert(['path' => $path]);
            if (--$limit <= 0) {
                break;
            }
        }
    }

    /** يعيد إلى مجلد الخادم ما نقص من المرفقات، بعد استعادة قاعدة المزود. */
    public function restoreFiles(): int
    {
        $config = $this->config();
        $root = rtrim((string) config('erp.files_path'), '/') ?: throw new RuntimeException('ERP_FILES_PATH is not set');
        $n = 0;
        foreach (DB::connection('platform')->table('offsite_files')->orderBy('id')->pluck('path') as $path) {
            if (is_file("$root/$path") || str_contains($path, '..')) {
                continue;
            }
            is_dir(dirname("$root/$path")) || mkdir(dirname("$root/$path"), 0770, true);
            file_put_contents("$root/$path", self::decrypt($this->disk()->read($config['disk'], "offsite-files/$path.enc"), (string) $config['password']));
            $n++;
        }

        return $n;
    }

    /** لا تُعد محفوظة حتى تُقرأ من مكانها كما كُتبت. */
    private function put(array $config, string $path, string $content): int
    {
        $sealed = self::encrypt($content, (string) $config['password']);
        $this->disk()->write($config['disk'], $path, $sealed);
        if (! hash_equals(hash('sha256', $sealed), hash('sha256', $this->disk()->read($config['disk'], $path)))) {
            throw new RuntimeException('Stored copy does not match');
        }

        return strlen($sealed);
    }

    private function prune(array $config): void
    {
        $runs = DB::connection('platform')->table('offsite_runs')->whereNull('error')->orderByDesc('id')->get();
        foreach ($runs->skip(max(3, (int) ($config['keep'] ?: 14))) as $old) {
            foreach (json_decode($old->paths, true) as $path) {
                rescue(fn () => $this->disk()->delete($config['disk'], $path));
            }
            DB::connection('platform')->table('offsite_runs')->where('id', $old->id)->delete();
        }
        DB::connection('platform')->table('offsite_runs')->whereNotNull('error')->where('created_at', '<', now()->subDays(60))->delete();
    }

    private function disk(): Storage
    {
        return $this->storage->using($this->config());
    }

    /** صيغة openssl المعروفة، فتُفك بأمر واحد على أي جهاز دون هذا النظام. */
    public static function encrypt(string $data, string $password): string
    {
        $salt = random_bytes(8);
        $k = openssl_pbkdf2($password, $salt, 48, self::ROUNDS, 'sha256');

        return 'Salted__'.$salt.openssl_encrypt($data, 'aes-256-cbc', substr($k, 0, 32), OPENSSL_RAW_DATA, substr($k, 32));
    }

    public static function decrypt(string $data, string $password): string
    {
        $k = openssl_pbkdf2($password, substr($data, 8, 8), 48, self::ROUNDS, 'sha256');
        $out = str_starts_with($data, 'Salted__') ? openssl_decrypt(substr($data, 16), 'aes-256-cbc', substr($k, 0, 32), OPENSSL_RAW_DATA, substr($k, 32)) : false;

        return $out === false ? throw new RuntimeException('Wrong password or damaged file') : $out;
    }
}
