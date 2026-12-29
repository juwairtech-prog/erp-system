<?php

namespace App\Modules\Office\Services;

use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\StoredFile;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\Storage;
use App\Modules\Office\Models\ChatMessage;
use App\Modules\Office\Models\ChatRoom;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * محادثات الموظفين. العضوية وحدها تفتح المحادثة: لا صلاحية في النظام تفتح محادثة ليس صاحبها عضوًا فيها، ولا دور مدير النظام.
 */
class Chat
{
    public const PAGE = 40;

    public function __construct(private Storage $storage) {}

    /** فروع عمل المستخدم. الوصول إلى كل الفروع لا يجعله عضوًا في محادثاتها. @return list<int> */
    public function branchIds(User $user): array
    {
        return collect([$user->employee?->branch_id])->merge($user->all_branches ? [] : $user->branches()->pluck('branches.id'))->filter()->unique()->values()->all();
    }

    /** محادثات المستخدم: الشركة، ثم فروعه، ثم الخاصة الأحدث فالأحدث. */
    public function rooms(User $user): Collection
    {
        $branches = Branch::whereIn('id', $this->branchIds($user))->where('is_active', true)->orderBy('number')->get();
        $keys = ['company', ...$branches->map(fn ($b) => "branch:$b->id")];
        foreach (array_diff($keys, ChatRoom::whereIn('key', $keys)->pluck('key')->all()) as $key) {
            ChatRoom::firstOrCreate(['key' => $key], $key === 'company' ? ['type' => 'company'] : ['type' => 'branch', 'branch_id' => (int) substr($key, 7)]);
        }
        $shared = ChatRoom::with('branch')->whereIn('key', $keys)->get()->sortBy(fn ($r) => array_search($r->key, $keys, true));
        $direct = $this->direct($user)->with(['members' => fn ($q) => $q->whereKeyNot($user->id)->with('employee')])->whereHas('messages')->withMax('messages', 'id')->orderByDesc('messages_max_id')->limit(100)->get();
        $unread = $this->unreadByRoom($user);

        return $shared->values()->concat($direct)->each(fn ($r) => $r->setAttribute('unread', $unread[$r->id] ?? 0));
    }

    private function direct(User $user): Builder
    {
        return ChatRoom::where('type', 'direct')->whereHas('members', fn ($q) => $q->where('users.id', $user->id));
    }

    public function with(User $me, User $other): ChatRoom
    {
        $ids = [$me->id, $other->id];
        sort($ids);

        return DB::transaction(function () use ($ids) {
            $room = ChatRoom::firstOrCreate(['key' => 'direct:'.implode(':', $ids)], ['type' => 'direct']);
            $room->members()->syncWithoutDetaching($ids);

            return $room;
        });
    }

    /** المحادثة لعضوها فقط، وغيره كأنها غير موجودة. */
    public function find(User $user, int $id): ChatRoom
    {
        $room = ChatRoom::with('branch')->findOrFail($id);
        $ok = match ($room->type) {
            'company' => true,
            'branch' => $room->branch->is_active && in_array($room->branch_id, $this->branchIds($user), true),
            default => $room->members()->where('users.id', $user->id)->exists(),
        };
        abort_unless($ok, 404);
        $last = (int) $room->messages()->max('id');
        DB::table('chat_members')->insertOrIgnore(['chat_room_id' => $room->id, 'user_id' => $user->id, 'from_id' => $last, 'read_id' => $last]);

        return $room;
    }

    /** الأعضاء النشطون الآن. */
    public function people(ChatRoom $room): Builder
    {
        $q = User::where('is_active', true)->whereDoesntHave('employee', fn ($e) => $e->where('left_on', '<', now()->format('Y-m-d')));

        return match ($room->type) {
            'company' => $q,
            'branch' => $q->where(fn ($w) => $w->whereHas('employee', fn ($e) => $e->where('branch_id', $room->branch_id))
                ->orWhere(fn ($u) => $u->where('all_branches', false)->whereHas('branches', fn ($b) => $b->where('branches.id', $room->branch_id)))),
            default => $q->whereIn('id', $room->members()->select('users.id')),
        };
    }

    public function title(ChatRoom $room, User $me): string
    {
        return match ($room->type) {
            'company' => __('كل الشركة'),
            'branch' => str_contains($room->branch->name, 'فرع') ? $room->branch->name : __('فرع :v1', ['v1' => $room->branch->name]),
            default => $this->other($room, $me)?->name ?? '',
        };
    }

    public function other(ChatRoom $room, User $me): ?User
    {
        return $room->type === 'direct' ? $room->loadMissing('members.employee')->members->firstWhere('id', '!=', $me->id) : null;
    }

    public function send(ChatRoom $room, User $from, string $text, ?UploadedFile $upload): ChatMessage
    {
        $data = ['text' => $text];
        $file = null;
        if ($upload) {
            $data['file'] = ['name' => mb_substr(preg_replace('/[\x00-\x1f\/\\\\]+/u', ' ', $upload->getClientOriginalName()) ?: 'file', 0, 150), 'mime' => $upload->getMimeType() ?: 'application/octet-stream', 'size' => $upload->getSize()];
            // اسم الملف ومحتواه لا يظهران في مكان التخزين
            $file = $this->storage->save('chat', 'application/octet-stream', Crypt::encryptString($upload->getContent()), $from->id);
        }

        return DB::transaction(function () use ($room, $from, $data, $file) {
            $m = $room->messages()->create(['user_id' => $from->id, 'content' => Crypt::encryptString(json_encode($data, JSON_UNESCAPED_UNICODE)), 'file_id' => $file?->id]);
            // كل عضو اليوم تصله هذه الرسالة، ومن انضم بعدها لا يراها
            DB::table('chat_members')->insertOrIgnore($this->people($room)->pluck('id')->map(fn ($id) => ['chat_room_id' => $room->id, 'user_id' => $id, 'from_id' => $m->id - 1, 'read_id' => $m->id - 1])->all());
            $this->read($room, $from, $m->id);

            return $m;
        });
    }

    /** رسائل العضو مرتبة من الأقدم. */
    public function messages(ChatRoom $room, User $user, ?int $after = null, ?int $before = null): Collection
    {
        $from = (int) DB::table('chat_members')->where('chat_room_id', $room->id)->where('user_id', $user->id)->value('from_id');
        $q = $room->messages()->with('user.employee')->where('id', '>', max($from, $after ?? 0))->when($before, fn ($q) => $q->where('id', '<', $before));

        return $after !== null ? $q->orderBy('id')->limit(200)->get() : $q->latest('id')->limit(self::PAGE)->get()->reverse()->values();
    }

    public function message(ChatRoom $room, User $user, int $id): ChatMessage
    {
        $from = (int) DB::table('chat_members')->where('chat_room_id', $room->id)->where('user_id', $user->id)->value('from_id');

        return $room->messages()->where('id', '>', $from)->whereNull('deleted_at')->findOrFail($id);
    }

    public function read(ChatRoom $room, User $user, int $id): void
    {
        DB::table('chat_members')->where('chat_room_id', $room->id)->where('user_id', $user->id)->where('read_id', '<', $id)->update(['read_id' => $id]);
    }

    /** الحذف نهائي ولكل الأعضاء، ويبقى مكانها فقط. */
    public function delete(ChatMessage $m): void
    {
        $file = $m->file_id;
        $m->update(['content' => null, 'file_id' => null, 'deleted_at' => now()]);
        $file && ($f = StoredFile::find($file)) && $this->storage->forget($f);
    }

    /** @return array<int, int> رقم المحادثة وعدد ما لم يُقرأ فيها، دون المكتومة */
    public function unreadByRoom(User $user): array
    {
        return DB::table('chat_members as cm')->join('chat_rooms as r', 'r.id', '=', 'cm.chat_room_id')->join('chat_messages as m', fn ($j) => $j->on('m.chat_room_id', '=', 'cm.chat_room_id')->on('m.id', '>', 'cm.read_id')->on('m.id', '>', 'cm.from_id'))
            ->where('cm.user_id', $user->id)->where('cm.muted', false)->where('m.user_id', '!=', $user->id)->whereNull('m.deleted_at')
            ->where(fn ($q) => $q->where('r.type', '!=', 'branch')->orWhereIn('r.branch_id', $this->branchIds($user)))
            ->groupBy('cm.chat_room_id')->selectRaw('cm.chat_room_id as id, COUNT(*) as n')->pluck('n', 'id')->all();
    }
}
