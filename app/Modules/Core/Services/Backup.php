<?php

namespace App\Modules\Core\Services;

use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

/** نسخة احتياطية كاملة لقاعدة البيانات بلا أدوات خارجية: ملف SQL مضغوط، جملة واحدة في كل سطر. */
class Backup
{
    private const HEADER = '-- erp backup v1';
    private const FOOTER = '-- end of backup';
    /** جداول مؤقتة تُنسخ بنيتها دون محتواها */
    private const EMPTY = ['sessions', 'cache', 'cache_locks', 'password_reset_tokens'];

    /** يكتب الملف المضغوط. لقطة واحدة ثابتة، فلا تختلط بعمليات تجري أثناء النسخ. */
    public function write(string $path): void
    {
        // قاعدة الشركة الحالية وحدها
        $source = DB::getDefaultConnection();
        config(['database.connections.backup' => ['options' => (config("database.connections.$source.options") ?? []) + [PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false]] + config("database.connections.$source")]);
        $pdo = DB::connection('backup')->getPdo();
        $out = gzopen($path, 'wb6') ?: throw new RuntimeException('Cannot write backup');
        try {
            $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
            gzwrite($out, self::HEADER.' '.now()->format('Y-m-d H:i')."\n");
            $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($tables as $table) {
                $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetchAll(PDO::FETCH_NUM)[0][1];
                gzwrite($out, "DROP TABLE IF EXISTS `$table`;\n".str_replace("\n", ' ', $create).";\n");
                if (in_array($table, self::EMPTY, true)) {
                    continue;
                }
                $rows = $pdo->query("SELECT * FROM `$table`");
                $batch = [];
                $size = 0;
                while ($row = $rows->fetch(PDO::FETCH_NUM)) {
                    $batch[] = $line = '('.implode(',', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), $row)).')';
                    if (($size += strlen($line)) > 200000) {
                        gzwrite($out, "INSERT INTO `$table` VALUES ".implode(',', $batch).";\n");
                        [$batch, $size] = [[], 0];
                    }
                }
                if ($batch) {
                    gzwrite($out, "INSERT INTO `$table` VALUES ".implode(',', $batch).";\n");
                }
            }
            gzwrite($out, self::FOOTER."\n");
            $pdo->exec('COMMIT');
        } finally {
            gzclose($out);
            DB::purge('backup');
        }
    }

    /** يستبدل قاعدة البيانات الحالية بمحتوى الملف. يفحص اكتمال الملف قبل أن يحذف شيئًا. */
    public function restore(string $path): int
    {
        $this->check($path);
        $pdo = DB::connection()->getPdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $count = 0;
        foreach ($this->lines($path) as $line) {
            if (! str_starts_with($line, '--')) {
                // ترتيب حروف خاص بـ MySQL 8 لا تعرفه MariaDB في الاستضافات العادية
                $pdo->exec(str_starts_with($line, 'CREATE TABLE') ? str_replace('utf8mb4_0900_ai_ci', 'utf8mb4_unicode_ci', $line) : $line);
                $count++;
            }
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

        return $count;
    }

    /** يتأكد من اكتمال الملف دون أن يغيّر شيئًا. */
    public function check(string $path): void
    {
        $first = $last = null;
        foreach ($this->lines($path) as $line) {
            $first ??= $line;
            $last = $line;
        }
        if (! str_starts_with((string) $first, self::HEADER) || $last !== self::FOOTER) {
            throw new RuntimeException('Backup file is incomplete or not an ERP backup');
        }
    }

    private function lines(string $path): \Generator
    {
        $in = gzopen($path, 'rb') ?: throw new RuntimeException('Cannot read backup');
        while (($line = gzgets($in)) !== false) {
            yield rtrim($line, "\n");
        }
        gzclose($in);
    }
}
