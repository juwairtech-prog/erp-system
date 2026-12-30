<?php
/**
 * مثبّت النظام على الاستضافات العادية. يعمل مرة واحدة ثم يحذف نفسه.
 * لا يعمل إن كان النظام مركبًا، ولا دون رمز التركيب المكتوب في INSTALL.html.
 */
const INSTALL_CODE = '__INSTALL_CODE__';
$root = dirname(__DIR__);
$env = "$root/.env";
header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');
set_time_limit(0);
ini_set('display_errors', '0');
$h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES);
$post = fn (string $k) => is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';

if (file_exists($env) || getenv('APP_KEY')) {
    http_response_code(404);
    exit('النظام مركب من قبل. احذف الملف public/install.php.');
}

$need = ['PHP 8.3 أو أحدث (الحالي '.PHP_VERSION.')' => PHP_VERSION_ID >= 80300];
foreach (['pdo_mysql', 'mbstring', 'openssl', 'zip', 'gd', 'intl', 'exif', 'fileinfo', 'dom', 'curl', 'ctype', 'tokenizer', 'session'] as $ext) {
    $need["إضافة $ext"] = extension_loaded($ext);
}
foreach (['.', 'storage', 'bootstrap/cache'] as $dir) {
    $need['الكتابة في مجلد '.($dir === '.' ? 'النظام' : $dir)] = is_writable("$root/$dir");
}
$missing = array_keys(array_filter($need, fn ($ok) => ! $ok));
$move = glob("$root/storage/import/*.zip") ?: [];
$error = $done = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ! $missing) {
    try {
        if (! hash_equals(INSTALL_CODE, $post('code'))) {
            sleep(2);
            throw new RuntimeException('رمز التركيب غير صحيح. تجده في الملف INSTALL.html داخل الحزمة.');
        }
        $url = rtrim($post('url'), '/');
        if (! filter_var($url, FILTER_VALIDATE_URL) || ! preg_match('#^https?://#', $url)) {
            throw new RuntimeException('اكتب رابط الموقع كاملًا، مثل https://erp.example.com');
        }
        if (! preg_match('/^[A-Za-z0-9_]{1,50}$/', $post('database'))) {
            throw new RuntimeException('اسم قاعدة البيانات حروف إنجليزية وأرقام وشرطة سفلية فقط.');
        }
        try {
            $pdo = new PDO('mysql:host='.preg_replace('/[^A-Za-z0-9._:-]/', '', $post('host')).';port='.((int) $post('port') ?: 3306).';charset=utf8mb4', $post('user'), $_POST['password'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 10]);
        } catch (PDOException $e) {
            throw new RuntimeException('تعذر الاتصال بقاعدة البيانات. راجع الخادم واسم المستخدم وكلمة المرور. ('.$e->getMessage().')');
        }
        foreach ([$post('database'), $post('database').'_platform'] as $name) {
            try {
                $pdo->exec("USE `$name`");
            } catch (PDOException) {
                try {
                    $pdo->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                    $pdo->exec("USE `$name`");
                } catch (PDOException) {
                    throw new RuntimeException("القاعدة $name غير موجودة، أو لا يملك المستخدم صلاحية عليها. أنشئها من لوحة الاستضافة واربط بها المستخدم بكل الصلاحيات.");
                }
            }
            if ($pdo->query('SHOW TABLES')->fetch()) {
                throw new RuntimeException("القاعدة $name ليست فارغة. استخدم قاعدة جديدة حتى لا تضيع بيانات موجودة.");
            }
        }
        // قواعد الشركات التي فيها بيانات قبل التركيب لا تُمس أبدًا
        $companies = fn (bool $used) => array_values(array_filter($pdo->query('SELECT schema_name FROM information_schema.schemata')->fetchAll(PDO::FETCH_COLUMN), fn ($n) => str_starts_with($n, $post('database').'_c') && $used === (bool) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '.$pdo->quote($n))->fetchColumn()));
        $keep = $companies(true);
        // قيمة آمنة داخل علامتي اقتباس في ملف .env
        $quote = fn (string $v) => '"'.addcslashes($v, "\\\"\$").'"';
        $setup = substr(preg_replace('/[^A-Za-z0-9]/', '', base64_encode(random_bytes(40))), 0, 12);
        $files = "$root/storage/app/erp";
        is_dir($files) || mkdir($files, 0770, true);
        foreach (['storage/logs', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views'] as $dir) {
            is_dir("$root/$dir") || mkdir("$root/$dir", 0770, true);
        }
        $lines = ['APP_NAME' => 'نظام ERP', 'APP_ENV' => 'production', 'APP_KEY' => null, 'APP_DEBUG' => 'false', 'APP_URL' => $url, 'SETUP_KEY' => $setup, 'DB_CONNECTION' => 'mysql', 'DB_HOST' => $post('host'), 'DB_PORT' => (string) ((int) $post('port') ?: 3306), 'DB_DATABASE' => $post('database'), 'DB_USERNAME' => $post('user'), 'DB_PASSWORD' => (string) ($_POST['password'] ?? ''), 'SESSION_DRIVER' => 'database', 'SESSION_SECURE_COOKIE' => str_starts_with($url, 'https://') ? 'true' : 'false', 'CACHE_STORE' => 'file', 'QUEUE_CONNECTION' => 'sync', 'LOG_CHANNEL' => 'daily', 'ERP_FILES_PATH' => $files];
        $text = '';
        foreach ($lines as $k => $v) {
            $text .= $k.'='.($k === 'APP_KEY' ? 'base64:'.base64_encode(random_bytes(32)) : $quote($v))."\n";
        }
        umask(0077);
        if (file_put_contents($env, $text) === false) {
            throw new RuntimeException('تعذر حفظ ملف الإعداد .env في مجلد النظام.');
        }
        umask(0022);
        try {
            require "$root/vendor/autoload.php";
            $app = require "$root/bootstrap/app.php";
            $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
            $run = function (string $command, array $args = []) {
                if (Illuminate\Support\Facades\Artisan::call($command, $args) !== 0) {
                    throw new RuntimeException(Illuminate\Support\Facades\Artisan::output());
                }
            };
            $run('erp:migrate');
            $imported = false;
            if ($move && $post('import') === '1') {
                $run('erp:import', ['file' => $move[0], '--password' => (string) ($_POST['file_password'] ?? ''), '--force' => true]);
                $imported = true;
                @unlink($move[0]);
            }
        } catch (Throwable $e) {
            @unlink($env);
            // القواعد كانت فارغة قبل قليل، فتعود فارغة ليعاد التركيب
            foreach ([$post('database'), $post('database').'_platform', ...array_diff($companies(true), $keep)] as $name) {
                $pdo->exec("USE `$name`");
                $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
                foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
                    $pdo->exec("DROP TABLE `$table`");
                }
            }
            $why = $e instanceof Illuminate\Validation\ValidationException ? implode(' ', array_merge(...array_values($e->errors()))) : $e->getMessage();
            throw new RuntimeException('لم يكتمل التركيب، ولم يُحفظ شيء: '.$why);
        }
        $done = ['url' => $url, 'setup' => $setup, 'imported' => $imported, 'removed' => @unlink(__FILE__)];
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
$field = fn (string $name, string $label, string $value = '', string $type = 'text', string $hint = '') => '<label>'.$label.'<input name="'.$name.'" type="'.$type.'" dir="ltr" value="'.($type === 'password' ? '' : $h($post($name) ?: $value)).'" '.($name === 'password' || $name === 'file_password' ? '' : 'required').' autocomplete="off">'.($hint ? "<small>$hint</small>" : '').'</label>';
$guess = ((! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' ? 'https://' : 'http://').preg_replace('/[^A-Za-z0-9.:-]/', '', $_SERVER['HTTP_HOST'] ?? '');
?>
<!doctype html><html lang="ar" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>تركيب النظام</title>
<style>body{margin:0;background:#f3f5fa;color:#1c2540;font:16px/1.7 Tahoma,Arial,sans-serif}main{max-width:620px;margin:32px auto;padding:0 16px}.card{background:#fff;border:1px solid #d9deea;border-radius:10px;padding:24px;margin-bottom:20px}h1,h2{color:#0a0f4f;margin:0 0 12px}h1{font-size:26px}h2{font-size:19px}label{display:block;font-weight:bold;margin-bottom:14px}label.check{font-weight:normal}input:not([type=checkbox]){display:block;box-sizing:border-box;width:100%;min-height:44px;padding:8px 12px;margin-top:4px;border:1px solid #8d99b5;border-radius:6px;font:inherit}small{display:block;font-weight:normal;color:#56617c}button{min-height:46px;padding:0 28px;border:0;border-radius:6px;background:#1f3aa5;color:#fff;font:bold 16px Tahoma,Arial;cursor:pointer}.bad{border-color:#e0a3a3;background:#fff3f3;color:#8c1c1c}.ok{border-color:#9ccfc0;background:#effaf6}code{direction:ltr;unicode-bidi:isolate;display:inline-block;background:#eef1f8;padding:2px 8px;border-radius:4px;word-break:break-all}</style>
<main><h1>تركيب النظام</h1>
<?php if ($done) { ?>
<div class="card ok"><h2>اكتمل التركيب</h2>
<?php if ($done['imported']) { ?><p>نُقلت كل الشركات والمرفقات. ادخل بأسماء المستخدمين وكلمات المرور نفسها.</p><p>حُذف ملف النقل من الاستضافة. احتفظ بنسختك منه.</p><?php } else { ?><p>مفتاح الإعداد، وتحتاجه مرة واحدة: <code><?= $h($done['setup']) ?></code></p><p>أنشئ شركتك أولًا، ثم حساب المزود بالمفتاح نفسه.</p><?php } ?>
<p><a href="<?= $h($done['url'].($done['imported'] ? '/c/main' : '/setup')) ?>">فتح النظام</a> &nbsp; <a href="<?= $h($done['url'].($done['imported'] ? '/platform' : '/platform/setup')) ?>">بوابة المزود</a></p></div>
<div class="card"><h2>خطوة أخيرة: النسخ الليلي</h2><p>من لوحة الاستضافة افتح Cron Jobs، وأضف هذا الأمر كل دقيقة:</p><p><code>* * * * * php <?= $h($root) ?>/artisan schedule:run</code></p></div>
<?php if (! $done['removed']) { ?><div class="card bad">احذف الملف <code>public/install.php</code> الآن.</div><?php } ?>
<?php } elseif ($missing) { ?>
<div class="card bad"><h2>ينقص الاستضافة ما يلي</h2><ul><?php foreach ($missing as $m) { ?><li><?= $h($m) ?></li><?php } ?></ul><p>فعّلها من لوحة الاستضافة (Select PHP Version)، ثم أعد تحميل الصفحة.</p></div>
<?php } else { ?>
<?php if ($error) { ?><div class="card bad" role="alert"><?= $h($error) ?></div><?php } ?>
<form method="post" onsubmit="this.b.disabled=true;this.b.textContent='جارٍ التركيب، لا تغلق الصفحة'">
<div class="card"><?= $field('code', 'رمز التركيب', '', 'text', 'مكتوب في الملف INSTALL.html داخل الحزمة.') ?><?= $field('url', 'رابط الموقع', $guess) ?></div>
<div class="card"><h2>قاعدة البيانات</h2><?= $field('host', 'الخادم', 'localhost') ?><?= $field('port', 'المنفذ', '3306') ?><?= $field('database', 'اسم القاعدة', '', 'text', 'ويلزم معها قاعدة ثانية بالاسم نفسه وبعده _platform، وقاعدة لكل شركة مشتركة بعده _c2 ثم _c3') ?><?= $field('user', 'اسم المستخدم') ?><?= $field('password', 'كلمة المرور', '', 'password') ?></div>
<div class="card"><h2>نقل البيانات من موقعك الحالي</h2>
<?php if ($move) { ?><p>وُجد ملف النقل: <code><?= $h(basename($move[0])) ?></code></p><label class="check"><input type="checkbox" name="import" value="1" checked> انقل كل الشركات منه</label><?= $field('file_password', 'كلمة مرور الملف', '', 'password') ?>
<?php } else { ?><p>لم يوجد ملف نقل، فسيبدأ النظام فارغًا. للنقل: ضع الملف في المجلد <code>storage/import</code> ثم أعد تحميل الصفحة.</p><?php } ?></div>
<button name="b">تركيب النظام</button></form>
<?php } ?>
</main></html>
