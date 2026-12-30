<?php

namespace App\Modules\Platform\Services;

use App\Modules\Core\Services\Backup;
use App\Modules\Platform\Models\Company;
use App\Modules\Platform\Models\PlatformAdmin;
use App\Modules\Platform\Support\Changelog;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use ZipArchive;

/**
 * نقل النظام كاملًا إلى استضافة أخرى: ملف واحد فيه قواعد كل الشركات وقاعدة المزود والمرفقات ومفتاح النظام.
 * الملف مشفر بكلمة مرور لأن المفتاح الذي فيه يفتح المحادثات وأسرار التكاملات. يُفتح ببرنامج 7-Zip.
 */
class Transfer
{
    public function __construct(private Tenancy $tenancy, private Backup $backup, private Updates $updates, private Companies $companies) {}

    public function export(string $path, string $password): void
    {
        $dir = $this->temp();
        try {
            $zip = new ZipArchive;
            $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true || throw new RuntimeException('Cannot write the file');
            $zip->setPassword($password);
            $add = function (string $file, string $name) use ($zip) {
                $zip->addFile($file, $name) && $zip->setEncryptionName($name, ZipArchive::EM_AES_256) || throw new RuntimeException("Cannot add $name");
                $zip->setCompressionName($name, ZipArchive::CM_STORE);
            };
            $this->updates->platformBackup("$dir/platform.sql.gz");
            $add("$dir/platform.sql.gz", 'databases/platform.sql.gz');
            $codes = [];
            foreach (Company::where('is_ready', true)->orderBy('id')->get() as $c) {
                $this->tenancy->run($c, fn () => $this->backup->write("$dir/$c->code.sql.gz"));
                $add("$dir/$c->code.sql.gz", "databases/$c->code.sql.gz");
                $codes[] = $c->code;
            }
            $root = rtrim((string) config('erp.files_path'), '/');
            foreach ($root === '' ? [] : glob("$root/company-*/files/*/*") as $full) {
                if (is_file($full) && ! str_ends_with($full, '.part')) {
                    $add($full, 'files/'.substr($full, strlen($root) + 1));
                }
            }
            file_put_contents("$dir/manifest.json", json_encode(['format' => 1, 'version' => Changelog::current(), 'at' => now()->format('Y-m-d H:i'), 'key' => config('app.key'), 'companies' => $codes], JSON_PRETTY_PRINT));
            $add("$dir/manifest.json", 'manifest.json');
            $zip->close() || throw new RuntimeException('Cannot finish the file');
        } finally {
            $this->clean($dir);
        }
    }

    /** نظام جديد: لا مستخدم فيه ولا حساب مزود، فلا يضيع شيء بالاستبدال. */
    public function isEmpty(): bool
    {
        return ! DB::connection('mysql')->table('users')->exists() && ! PlatformAdmin::exists() && ! Company::whereNotNull('database')->exists();
    }

    /** @return array{companies: list<string>, files: int, key: string} */
    public function import(string $path, string $password): array
    {
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::RDONLY) === true || throw new RuntimeException('Not a valid transfer file');
        $zip->setPassword($password);
        $m = json_decode((string) $zip->getFromName('manifest.json'), true);
        if (! is_array($m) || ($m['format'] ?? null) !== 1 || ! is_string($m['key'] ?? null)) {
            throw new RuntimeException('Wrong password, or not a transfer file from this system');
        }
        if (version_compare($m['version'], Changelog::current(), '>')) {
            throw new RuntimeException("The file is from version $m[version]. Install that version or newer first");
        }
        $dir = $this->temp();
        try {
            // تُستخرج كل القواعد وتُفحص قبل تغيير أي شيء
            foreach (['platform', ...$m['companies']] as $name) {
                preg_match('/^[a-z0-9_-]+$/i', $name) || throw new RuntimeException('Bad company code');
                $this->extract($zip, "databases/$name.sql.gz", "$dir/$name.sql.gz");
                $this->backup->check("$dir/$name.sql.gz");
            }
            $before = DB::getDefaultConnection();
            try {
                DB::setDefaultConnection('platform');
                $this->backup->restore("$dir/platform.sql.gz");
            } finally {
                DB::setDefaultConnection($before);
            }
            // أسماء القواعد تتبع الاستضافة الجديدة
            $moved = Company::whereNotNull('database')->where('is_ready', true)->orderBy('id')->get();
            Company::whereIn('id', $moved->modelKeys())->update(['database' => DB::raw("CONCAT('moving_', id)")]);
            foreach ($moved as $c) {
                [$name] = $this->companies->newDatabase($c->id);
                $c->newQuery()->whereKey($c->id)->update(['database' => $name]);
            }
            foreach (Company::whereIn('code', $m['companies'])->orderBy('id')->get() as $c) {
                $this->tenancy->run($c, fn () => $this->backup->restore("$dir/$c->code.sql.gz"));
            }
            $files = $this->files($zip);
        } finally {
            $this->clean($dir);
            $zip->close();
        }
        // الملف قد يكون من إصدار أقدم
        $this->companies->migrateAll();

        return ['companies' => $m['companies'], 'files' => $files, 'key' => $m['key']];
    }

    private function files(ZipArchive $zip): int
    {
        $root = rtrim((string) config('erp.files_path'), '/');
        $n = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (! preg_match('#^files/(company-\d+/files/[\w-]+/\w+)$#D', $name, $found)) {
                continue;
            }
            $root !== '' || throw new RuntimeException('Set ERP_FILES_PATH first, this file has attachments');
            is_dir(dirname("$root/$found[1]")) || mkdir(dirname("$root/$found[1]"), 0770, true);
            $this->extract($zip, $name, "$root/$found[1]");
            $n++;
        }

        return $n;
    }

    private function extract(ZipArchive $zip, string $name, string $to): void
    {
        $in = $zip->getStream($name) ?: throw new RuntimeException("Missing $name");
        $size = file_put_contents($to, $in);
        fclose($in);
        $size === $zip->statName($name)['size'] || throw new RuntimeException("Damaged $name");
    }

    private function temp(): string
    {
        $dir = sys_get_temp_dir().'/erp-move-'.bin2hex(random_bytes(8));
        mkdir($dir, 0700);

        return $dir;
    }

    private function clean(string $dir): void
    {
        array_map('unlink', glob("$dir/*"));
        rmdir($dir);
    }
}
