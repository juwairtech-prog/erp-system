<?php

namespace App\Modules\Office\Http\Controllers;

use App\Modules\Core\Models\StoredFile;
use App\Modules\Core\Models\User;
use App\Modules\Core\Services\Mailer;
use App\Modules\Core\Services\Storage;
use App\Modules\HR\Models\Employee;
use App\Modules\Office\Models\Message;
use App\Modules\Office\Services\Messenger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MessageController
{
    public const FILES = ['nullable', 'file', 'max:5120', 'extensions:pdf,png,jpg,jpeg,doc,docx,xls,xlsx,csv,txt,zip'];

    public function index(Request $request)
    {
        $box = $request->validate(['box' => ['nullable', Rule::in(['in', 'out'])], 'q' => ['nullable', 'string', 'max:100']]) + ['box' => 'in'];
        $user = $request->user();

        return view('office.messages', ['box' => $box['box'] ?? 'in', 'messages' => Message::with(['sender.employee', 'recipients' => fn ($q) => $q->select('users.id', 'users.name')])->withCount('files')
            ->when(($box['box'] ?? 'in') === 'in', fn ($q) => $q->whereHas('recipients', fn ($r) => $r->where('users.id', $user->id)), fn ($q) => $q->where('sender_id', $user->id))
            ->when($box['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->whereLike('subject', "%$v%")->orWhereLike('body', "%$v%")))->latest('id')->paginate(25)->withQueryString()]);
    }

    public function create(Request $request, Mailer $mailer)
    {
        return view('office.message-form', ['users' => $this->people($request->user()), 'departments' => Messenger::departments(), 'email' => $mailer->ready()]);
    }

    public function store(Request $request, Messenger $messenger, Storage $storage)
    {
        $user = $request->user();
        $d = $request->validate(['reply_to' => ['nullable', 'integer'], 'audience' => ['required_without:reply_to', Rule::in(['people', 'department', 'branch', 'all'])], 'to' => ['array', 'max:200'], 'to.*' => ['integer'], 'department' => ['nullable', 'string', 'max:80'],
            'subject' => ['required_without:reply_to', 'nullable', 'string', 'max:150'], 'body' => ['required', 'string', 'max:10000'], 'files' => ['array', 'max:5'], 'files.*' => self::FILES]);
        $parent = null;
        if ($d['reply_to'] ?? null) {
            $source = Message::for($user)->with('recipients')->whereNotNull('sender_id')->findOrFail($d['reply_to']);
            $parent = $source->parent_id ? Message::findOrFail($source->parent_id) : $source;
            // الرد للمرسل، ومن رد على رسالته فللمستلمين
            $ids = $source->sender_id === $user->id ? $source->recipients->modelKeys() : [$source->sender_id];
            [$audience, $subject] = [$source->sender_id === $user->id ? $source->audience : $source->sender->name, str($source->subject)->start(__('رد: '))->limit(145)->value()];
        } else {
            $subject = $d['subject'];
            [$ids, $audience] = match ($d['audience']) {
                'people' => [$this->people($user)->whereIn('id', $d['to'] ?? [])->pluck('id'), ''],
                'department' => [Employee::withoutGlobalScopes()->working()->where('department', $d['department'] ?? '')->whereNotNull('user_id')->pluck('user_id'), __('قسم :v1', ['v1' => $d['department'] ?? ''])],
                'branch' => $this->wide($user, fn () => [User::where('is_active', true)->where(fn ($q) => $q->where('all_branches', true)->orWhereHas('branches', fn ($b) => $b->whereIn('branches.id', $user->accessibleBranches()->pluck('id'))))->pluck('id'), 'موظفو فروعي']),
                'all' => $this->wide($user, fn () => [User::where('is_active', true)->pluck('id'), 'كل الموظفين']),
            };
            $audience = $audience ?: User::whereIn('id', $ids)->orderBy('name')->limit(4)->pluck('name')->join('، ');
        }
        if (collect($ids)->reject(fn ($id) => $id === $user->id)->isEmpty()) {
            throw ValidationException::withMessages(['to' => __('اختر مستلمًا واحدًا على الأقل له حساب نشط.')]);
        }
        $files = array_map(fn ($f) => $storage->upload($f, $user->id), $request->file('files') ?? []);
        $m = $messenger->send($user, $ids, mb_substr($audience, 0, 190), $subject, $d['body'], $files, $parent, email: $request->boolean('email'));

        return $m ? redirect()->route('messages.show', $parent ?? $m)->with('ok', __('أُرسلت الرسالة.')) : back()->withErrors(['to' => __('اختر مستلمًا واحدًا على الأقل له حساب نشط.')])->withInput();
    }

    public function show(Request $request, int $message)
    {
        $user = $request->user();
        $m = Message::for($user)->findOrFail($message);
        // المحادثة كاملة، لكن ما ليس له أو منه لا يظهر
        $root = $m->parent_id ?? $m->id;
        $thread = Message::for($user)->with('sender.employee', 'recipients', 'files')->where(fn ($q) => $q->whereKey($root)->orWhere('parent_id', $root))->orderBy('id')->get();
        DB::table('message_recipients')->where('user_id', $user->id)->whereIn('message_id', $thread->modelKeys())->whereNull('read_at')->update(['read_at' => now()]);

        return view('office.message', ['thread' => $thread, 'last' => $thread->whereNotNull('sender_id')->last()]);
    }

    public function file(Request $request, Storage $storage, int $message, int $file)
    {
        abort_unless(Message::for($request->user())->findOrFail($message)->files()->whereKey($file)->exists(), 404);

        return $storage->response(StoredFile::findOrFail($file));
    }

    private function people(User $user)
    {
        return User::where('is_active', true)->whereKeyNot($user->id)->with('employee:id,user_id,name,department,job_title,photo_id', 'role')->orderBy('name')->get(['id', 'name', 'role_id']);
    }

    private function wide(User $user, callable $list): array
    {
        abort_unless($user->can('messages.all'), 403);

        return $list();
    }
}
