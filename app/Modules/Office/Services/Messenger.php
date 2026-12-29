<?php

namespace App\Modules\Office\Services;

use App\Modules\Core\Models\StoredFile;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\Mailer;
use App\Modules\HR\Models\Employee;
use App\Modules\Office\Models\Message;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** الرسائل الداخلية، وتنبيهات النظام للموظفين. */
class Messenger
{
    public function __construct(private Mailer $mailer) {}

    /** @param iterable<int> $to */
    public function send(?User $from, iterable $to, string $audience, string $subject, string $body, array $files = [], ?Message $parent = null, ?string $link = null, bool $email = false): ?Message
    {
        $ids = User::whereIn('id', collect($to)->unique())->where('is_active', true)->when($from, fn ($q) => $q->whereKeyNot($from->id))->pluck('id');
        if ($ids->isEmpty()) {
            return null;
        }
        $message = DB::transaction(function () use ($from, $ids, $audience, $subject, $body, $files, $parent, $link) {
            $message = Message::create(['sender_id' => $from?->id, 'parent_id' => $parent?->id, 'audience' => $audience, 'subject' => $subject, 'body' => $body, 'link' => $link]);
            $message->recipients()->attach($ids);
            $message->files()->attach(array_map(fn (StoredFile $f) => $f->id, $files));

            return $message;
        });
        if ($email && $this->mailer->ready()) {
            $this->copyByEmail($from, $ids, $subject, $body);
        }

        return $message;
    }

    /** تنبيه من النظام. */
    public function notify(iterable $to, string $subject, string $body, ?string $link = null): void
    {
        $this->send(null, $to, '', $subject, $body, link: $link);
    }

    /** نسخ البريد تُرسل بعد إرجاع الصفحة، فلا ينتظرها المستخدم. */
    private function copyByEmail(?User $from, Collection $ids, string $subject, string $body): void
    {
        $emails = Employee::withoutGlobalScopes()->whereIn('user_id', $ids)->whereNotNull('email')->limit(100)->pluck('email');
        $reply = $from?->employee?->email;
        $text = $body."\n\n".($from ? $from->name : '');
        $sender = $from?->id;
        defer(function () use ($emails, $subject, $text, $sender, $reply) {
            foreach ($emails as $email) {
                $this->mailer->send($email, $subject, $text, [], $sender, $reply);
            }
        });
    }

    public static function unread(User $user): int
    {
        return DB::table('message_recipients')->where('user_id', $user->id)->whereNull('read_at')->count();
    }

    /** أقسام فيها موظفون لهم حسابات. */
    public static function departments(): Collection
    {
        return Employee::withoutGlobalScopes()->working()->whereNotNull('user_id')->whereNotNull('department')->distinct()->orderBy('department')->pluck('department');
    }
}
