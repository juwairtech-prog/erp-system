<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Models\Setting;
use App\Modules\Core\Support\SafeUrl;
use App\Modules\Core\Support\Secret;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Throwable;

/** بريد الشركة: من خادم بريدها SMTP، أو من خدمة إرسال تعمل عبر HTTPS حين تكون منافذ البريد مغلقة. */
class Mailer
{
    public const DRIVERS = ['off' => 'غير مفعّل', 'smtp' => 'خادم بريد SMTP', 'resend' => 'خدمة Resend', 'brevo' => 'خدمة Brevo'];

    public function ready(): bool
    {
        return Setting::get('mail_driver', 'off') !== 'off' && filled(Setting::get('mail_from'));
    }

    /** يرسل ويسجل النتيجة. لا يرمي خطأ. @param list<array{name: string, mime: string, content: string}> $files */
    public function send(string $to, string $subject, string $body, array $files = [], ?int $userId = null, ?string $replyTo = null): bool
    {
        $error = null;
        try {
            $this->ready() || throw new RuntimeException('Email is not configured');
            $this->deliver($to, $subject, $body, $files, $replyTo);
        } catch (Throwable $e) {
            // رسالة الخطأ قد تحوي اسم مستخدم البريد، فيُحفظ أولها فقط
            $error = Str::limit(trim(preg_replace('/\s+/', ' ', $e->getMessage())), 280);
        }
        DB::table('outgoing_emails')->insert(['user_id' => $userId, 'to' => $to, 'subject' => Str::limit($subject, 190), 'body' => $body, 'attachments' => Str::limit(implode('، ', array_column($files, 'name')), 240) ?: null, 'error' => $error, 'created_at' => now()]);

        return $error === null;
    }

    private function deliver(string $to, string $subject, string $body, array $files, ?string $replyTo): void
    {
        $from = (string) Setting::get('mail_from');
        $name = Setting::get('mail_from_name') ?: Setting::get('company_name', '');
        $secret = (string) Secret::get('mail_secret');
        $attach = fn ($key) => array_map(fn ($f) => [$key => $f['name'], 'content' => base64_encode($f['content'])], $files);
        $driver = Setting::get('mail_driver');

        if ($driver === 'smtp') {
            $host = (string) Setting::get('mail_host');
            SafeUrl::resolve($host) !== [] || throw new RuntimeException('Mail host is not allowed');
            $port = (int) Setting::get('mail_port', '587');
            $smtp = new EsmtpTransport($host, $port, $port === 465);
            $smtp->setUsername((string) Setting::get('mail_username'))->setPassword($secret);
            $smtp->setRequireTls(! config('erp.allow_private_hosts') && $port !== 465);
            $smtp->getStream()->setTimeout(20);
            $mail = (new Email)->from(new Address($from, $name))->to($to)->subject($subject)->text($body);
            $replyTo && $mail->replyTo($replyTo);
            foreach ($files as $f) {
                $mail->attach($f['content'], $f['name'], $f['mime']);
            }
            $smtp->send($mail);

            return;
        }
        $http = Http::timeout(30)->acceptJson();
        $r = $driver === 'resend'
            ? $http->withToken($secret)->post('https://api.resend.com/emails', array_filter(['from' => str_replace(['<', '>', '"', "\n", "\r"], '', $name)." <$from>", 'to' => [$to], 'subject' => $subject, 'text' => $body, 'reply_to' => $replyTo, 'attachments' => $attach('filename')]))
            : $http->withHeaders(['api-key' => $secret])->post('https://api.brevo.com/v3/smtp/email', array_filter(['sender' => ['name' => $name, 'email' => $from], 'to' => [['email' => $to]], 'subject' => $subject, 'textContent' => $body, 'replyTo' => $replyTo ? ['email' => $replyTo] : null, 'attachment' => $attach('name')]));
        if (! $r->successful()) {
            throw new RuntimeException($r->status().' '.($r->json('message') ?? ''));
        }
    }
}
