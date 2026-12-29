<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Models\Setting;
use App\Modules\Core\Models\StoredFile;
use App\Modules\Core\Support\SafeUrl;
use App\Modules\Core\Support\Secret;
use App\Modules\Platform\Services\Tenancy;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * مكان حفظ المرفقات والنسخ. تختاره كل شركة، ويمكن تغييره لاحقًا:
 * قاعدة البيانات، أو مجلد على الخادم، أو خادم ملفات WebDAV مثل Nextcloud وSynology، أو تخزين سحابي S3.
 */
class Storage
{
    public const DISKS = ['database' => 'قاعدة بيانات النظام', 'server' => 'مجلد على خادم النظام', 'webdav' => 'خادم ملفات الشركة (WebDAV)', 's3' => 'تخزين سحابي (S3)'];

    /** @var array<string, ?string>|null إعداد من خارج الشركة، مثل نسخ المزود */
    private ?array $config = null;

    public function __construct(private Tenancy $tenancy) {}

    /** نسخة تعمل بإعداد محدد بدل إعداد الشركة الحالية. */
    public function using(array $config): static
    {
        $copy = clone $this;
        $copy->config = $config;

        return $copy;
    }

    private function conf(string $key): ?string
    {
        if ($this->config !== null) {
            return $this->config[$key] ?? null;
        }

        return in_array($key, ['webdav_password', 's3_secret'], true) ? Secret::get($key) : Setting::get($key);
    }

    /** @return array<string, string> المتاح على هذا الخادم */
    public function available(): array
    {
        return array_filter(self::DISKS, fn ($k) => $k !== 'server' || config('erp.files_path'), ARRAY_FILTER_USE_KEY);
    }

    public function current(): string
    {
        $disk = Setting::get('storage_disk', 'database');

        return isset($this->available()[$disk]) ? $disk : 'database';
    }

    public function upload(UploadedFile $file, ?int $userId): StoredFile
    {
        return $this->save($file->getClientOriginalName(), $file->getMimeType() ?: 'application/octet-stream', $file->getContent(), $userId);
    }

    public function save(string $name, string $mime, string $content, ?int $userId = null, ?string $disk = null): StoredFile
    {
        $disk ??= $this->current();
        $row = ['disk' => $disk, 'name' => Str::limit(preg_replace('/[\x00-\x1f\/\\\\]+/u', ' ', $name) ?: 'file', 190, ''), 'mime' => $mime, 'size' => strlen($content), 'user_id' => $userId];
        if ($disk === 'database') {
            return StoredFile::create($row + ['content' => base64_encode($content)]);
        }
        $path = 'files/'.now()->format('Y-m').'/'.Str::random(40);
        try {
            $this->write($disk, $path, $content);
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['files' => __('تعذر الحفظ في مكان التخزين المحدد. راجع إعداد التكاملات.')]);
        }

        return StoredFile::create($row + ['path' => $path]);
    }

    public function content(StoredFile $file): string
    {
        return $file->disk === 'database' ? (string) base64_decode($file->content) : $this->read($file->disk, $file->path);
    }

    /** المرفق يُنزّل دائمًا ولا يُفتح داخل النظام، عدا الصور. */
    public function response(StoredFile $file, bool $inline = false): Response
    {
        return $this->send($this->content($file), $file->name, $file->mime, $inline);
    }

    public function send(string $content, string $name, string $mime, bool $inline = false): Response
    {
        $inline = $inline && in_array($mime, StoredFile::IMAGES, true);

        return response($content, 200, [
            'Content-Type' => $inline ? $mime : 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=86400',
            'Content-Security-Policy' => "default-src 'none'; sandbox", 'Content-Disposition' => ($inline ? 'inline' : 'attachment')."; filename=\"file\"; filename*=UTF-8''".rawurlencode($name),
        ]);
    }

    public function forget(StoredFile $file): void
    {
        if ($file->disk !== 'database') {
            rescue(fn () => $this->delete($file->disk, $file->path));
        }
        $file->delete();
    }

    /** ينقل الملفات السابقة إلى المكان الحالي. لا يُحذف الأصل إلا بعد نجاح الكتابة الجديدة. */
    public function moveAll(int $limit = 200): int
    {
        $to = $this->current();
        $moved = 0;
        foreach (StoredFile::where('disk', '!=', $to)->limit($limit)->pluck('id') as $id) {
            $file = StoredFile::findOrFail($id);
            $content = $this->content($file);
            [$from, $old] = [$file->disk, $file->path];
            $path = $to === 'database' ? null : 'files/'.now()->format('Y-m').'/'.Str::random(40);
            $path && $this->write($to, $path, $content);
            $file->update(['disk' => $to, 'path' => $path, 'content' => $path ? null : base64_encode($content)]);
            $from !== 'database' && rescue(fn () => $this->delete($from, $old));
            $moved++;
        }

        return $moved;
    }

    /** يكتب ملفًا صغيرًا ويقرؤه ويحذفه، ليتأكد من الإعداد قبل الاعتماد عليه. */
    public function test(string $disk): void
    {
        if ($disk === 'database') {
            return;
        }
        $path = 'files/test-'.Str::random(12);
        $this->write($disk, $path, 'ok');
        if ($this->read($disk, $path) !== 'ok') {
            throw new RuntimeException('Read back failed');
        }
        $this->delete($disk, $path);
    }

    public function write(string $disk, string $path, string $content): void
    {
        if ($disk === 'server') {
            $full = $this->local($path);
            if (! is_dir(dirname($full))) {
                mkdir(dirname($full), 0770, true);
            }
            if (file_put_contents($full.'.part', $content) !== strlen($content) || ! rename($full.'.part', $full)) {
                throw new RuntimeException('Cannot write file');
            }

            return;
        }
        if ($disk === 'webdav') {
            // المجلدات تُنشأ واحدًا بعد الآخر، والموجود منها يُتجاوز
            $dir = '';
            foreach (explode('/', dirname($path)) as $part) {
                $dir .= ($dir ? '/' : '').$part;
                $this->dav('MKCOL', $dir, '', [201, 405, 301, 409, 200]);
            }
            $this->dav('PUT', $path, $content, [200, 201, 204]);

            return;
        }
        $this->s3('PUT', $path, $content);
    }

    public function read(string $disk, string $path): string
    {
        return match ($disk) {
            'server' => file_get_contents($this->local($path)) ?: throw new RuntimeException('Cannot read file'),
            'webdav' => $this->dav('GET', $path, '', [200]),
            's3' => $this->s3('GET', $path),
        };
    }

    public function delete(string $disk, string $path): void
    {
        match ($disk) {
            'server' => @unlink($this->local($path)),
            'webdav' => $this->dav('DELETE', $path, '', [200, 204, 404]),
            's3' => $this->s3('DELETE', $path),
        };
    }

    private function local(string $path): string
    {
        $root = config('erp.files_path') ?: throw new RuntimeException('No server folder configured');

        return rtrim($root, '/').'/company-'.($this->tenancy->company()?->id ?? 0).'/'.$path;
    }

    private function dav(string $method, string $path, string $body, array $ok): string
    {
        $url = rtrim((string) $this->conf('webdav_url'), '/').'/'.$path;
        $r = Http::withOptions(SafeUrl::options($url))->withBasicAuth((string) $this->conf('webdav_user'), (string) $this->conf('webdav_password'))->timeout(120)
            ->send($method, $url, $body === '' ? [] : ['body' => $body]);
        if (! in_array($r->status(), $ok, true)) {
            throw new RuntimeException("WebDAV $method failed: ".$r->status());
        }

        return $r->body();
    }

    /** توقيع AWS الإصدار الرابع، وتقبله كل الخدمات المتوافقة مع S3. */
    private function s3(string $method, string $path, string $body = ''): string
    {
        $endpoint = rtrim((string) $this->conf('s3_endpoint'), '/');
        $region = $this->conf('s3_region') ?: 'auto';
        $uri = '/'.rawurlencode((string) $this->conf('s3_bucket')).'/'.implode('/', array_map('rawurlencode', explode('/', $path)));
        $host = parse_url($endpoint, PHP_URL_HOST).(parse_url($endpoint, PHP_URL_PORT) ? ':'.parse_url($endpoint, PHP_URL_PORT) : '');
        $time = gmdate('Ymd\THis\Z');
        $day = substr($time, 0, 8);
        $hash = hash('sha256', $body);
        $signed = 'host;x-amz-content-sha256;x-amz-date';
        $request = "$method\n$uri\n\nhost:$host\nx-amz-content-sha256:$hash\nx-amz-date:$time\n\n$signed\n$hash";
        $scope = "$day/$region/s3/aws4_request";
        $key = 'AWS4'.$this->conf('s3_secret');
        foreach ([$day, $region, 's3', 'aws4_request'] as $part) {
            $key = hash_hmac('sha256', $part, $key, true);
        }
        $signature = hash_hmac('sha256', "AWS4-HMAC-SHA256\n$time\n$scope\n".hash('sha256', $request), $key);
        $r = Http::withOptions(SafeUrl::options($endpoint))->timeout(120)->withHeaders([
            'x-amz-content-sha256' => $hash, 'x-amz-date' => $time, 'Authorization' => 'AWS4-HMAC-SHA256 Credential='.$this->conf('s3_key')."/$scope, SignedHeaders=$signed, Signature=$signature",
        ])->send($method, $endpoint.$uri, $body === '' ? [] : ['body' => $body]);
        if (! $r->successful()) {
            throw new RuntimeException("S3 $method failed: ".$r->status());
        }

        return $r->body();
    }
}
