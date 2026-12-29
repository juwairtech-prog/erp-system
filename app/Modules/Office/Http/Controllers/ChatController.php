<?php

namespace App\Modules\Office\Http\Controllers;

use App\Modules\Core\Models\StoredFile;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\Storage;
use App\Modules\Office\Models\ChatMessage;
use App\Modules\Office\Models\ChatRoom;
use App\Modules\Office\Services\Chat;
use App\Modules\Office\Services\Messenger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class ChatController
{
    public function __construct(private Chat $chat) {}

    public function index(Request $request)
    {
        return view('office.chat', $this->side($request->user()) + ['room' => null]);
    }

    public function show(Request $request, int $room)
    {
        $me = $request->user();
        $room = $this->chat->find($me, $room);
        $messages = $this->chat->messages($room, $me);
        $messages->isNotEmpty() && $this->chat->read($room, $me, $messages->last()->id);
        $other = $this->chat->other($room, $me);

        return view('office.chat', $this->side($me, $room) + [
            'room' => $room, 'title' => $this->chat->title($room, $me), 'other' => $other, 'messages' => $messages->map(fn ($m) => $this->row($m, $me))->values(), 'more' => $messages->count() === Chat::PAGE,
            'members' => $room->type === 'direct' ? null : $this->chat->people($room)->with('employee', 'role')->orderBy('name')->get(),
            'muted' => (bool) DB::table('chat_members')->where('chat_room_id', $room->id)->where('user_id', $me->id)->value('muted'),
            'closed' => $other && ! $this->chat->people($room)->whereKey($other->id)->exists(),
        ]);
    }

    public function start(Request $request)
    {
        $id = $request->validate(['user' => ['required', 'integer']])['user'];

        return redirect()->route('chat.show', $this->chat->with($request->user(), User::where('is_active', true)->whereKeyNot($request->user()->id)->findOrFail($id)));
    }

    /** الجديد بعد رقم، أو الأقدم قبل رقم. */
    public function messages(Request $request, int $room)
    {
        $d = $request->validate(['after' => ['required_without:before', 'integer', 'min:0'], 'before' => ['integer', 'min:1']]);
        $me = $request->user();
        $room = $this->chat->find($me, $room);
        $rows = $this->chat->messages($room, $me, isset($d['before']) ? null : (int) $d['after'], isset($d['before']) ? (int) $d['before'] : null);
        if (! isset($d['before']) && $rows->isNotEmpty()) {
            $this->chat->read($room, $me, $rows->last()->id);
        }

        return response()->json(['messages' => $rows->map(fn ($m) => $this->row($m, $me))->values(), 'more' => $rows->count() === Chat::PAGE,
            'deleted' => $room->messages()->where('deleted_at', '>=', now()->subMinutes(5))->pluck('id')]);
    }

    public function store(Request $request, int $room)
    {
        $d = $request->validate(['text' => ['required_without:file', 'nullable', 'string', 'max:4000'], 'file' => MessageController::FILES]);
        $me = $request->user();
        $room = $this->chat->find($me, $room);
        abort_if($room->type === 'direct' && $this->chat->people($room)->count() < 2, 422, __('حساب هذا الموظف موقوف.'));
        $m = $this->chat->send($room, $me, trim($d['text'] ?? ''), $request->file('file'));

        return response()->json(['message' => $this->row($m->load('user.employee'), $me)]);
    }

    public function destroy(Request $request, int $room, int $message)
    {
        $me = $request->user();
        $m = $this->chat->message($this->chat->find($me, $room), $me, $message);
        abort_unless($m->user_id === $me->id, 403);
        $this->chat->delete($m);

        return response()->json(['ok' => true]);
    }

    public function file(Request $request, Storage $storage, int $room, int $message)
    {
        $me = $request->user();
        $m = $this->chat->message($this->chat->find($me, $room), $me, $message);
        $about = $m->open()['file'] ?? abort(404);

        return $storage->send(Crypt::decryptString($storage->content($m->file ?? abort(404))), $about['name'], $about['mime'], true);
    }

    public function mute(Request $request, int $room)
    {
        $me = $request->user();
        $room = $this->chat->find($me, $room);
        DB::table('chat_members')->where('chat_room_id', $room->id)->where('user_id', $me->id)->update(['muted' => $request->boolean('muted')]);

        return back();
    }

    public function unread(Request $request)
    {
        return response()->json(['chat' => array_sum($this->chat->unreadByRoom($request->user())), 'messages' => Messenger::unread($request->user())]);
    }

    private function side(User $me, ?ChatRoom $open = null): array
    {
        $rooms = $this->chat->rooms($me);
        // محادثة خاصة فُتحت للتو ولا رسالة فيها بعد
        if ($open && ! $rooms->contains('id', $open->id)) {
            $rooms->push($open->setAttribute('unread', 0));
        }

        return ['rooms' => $rooms, 'chat' => $this->chat, 'users' => User::where('is_active', true)->whereKeyNot($me->id)->with('employee', 'role')->orderBy('name')->get()];
    }

    private function row(ChatMessage $m, User $me): array
    {
        $open = $m->open();
        $file = $open['file'] ?? null;

        return ['id' => $m->id, 'mine' => $m->user_id === $me->id, 'name' => $m->user->name, 'photo' => $m->user->employee?->photoUrl(), 'day' => $m->created_at->format('Y-m-d'), 'time' => $m->created_at->format('H:i'),
            'deleted' => $m->deleted_at !== null, 'text' => $open ? $open['text'] : ($m->deleted_at ? '' : __('تعذر فتح هذه الرسالة.')),
            'file' => $file && $m->file_id ? ['name' => $file['name'], 'size' => (int) ceil($file['size'] / 1024), 'image' => in_array($file['mime'], StoredFile::IMAGES, true), 'url' => route('chat.file', [$m->chat_room_id, $m->id], false)] : null];
    }
}
