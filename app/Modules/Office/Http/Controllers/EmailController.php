<?php

namespace App\Modules\Office\Http\Controllers;

use App\Modules\Core\Services\Mailer;
use App\Modules\Office\Models\Letter;
use App\Modules\Office\Services\LetterDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** بريد إلكتروني إلى خارج الشركة، مع خطاب رسمي مرفق إن وُجد. */
class EmailController
{
    public function index(Request $request, Mailer $mailer)
    {
        $user = $request->user();

        return view('office.emails', ['ready' => $mailer->ready(), 'letter' => $request->integer('letter') && $user->can('letters.manage') ? Letter::findOrFail($request->integer('letter')) : null,
            'emails' => DB::table('outgoing_emails')->where('user_id', $user->id)->orderByDesc('id')->limit(50)->get()]);
    }

    public function store(Request $request, Mailer $mailer, LetterDocument $letters)
    {
        $user = $request->user();
        $d = $request->validate(['to' => ['required', 'email:rfc', 'max:150'], 'subject' => ['required', 'string', 'max:150'], 'body' => ['required', 'string', 'max:10000'], 'letter_id' => ['nullable', 'integer'], 'files' => ['array', 'max:5'], 'files.*' => MessageController::FILES]);
        $files = array_map(fn ($f) => ['name' => $f->getClientOriginalName(), 'mime' => $f->getMimeType() ?: 'application/octet-stream', 'content' => $f->getContent()], $request->file('files') ?? []);
        if (($d['letter_id'] ?? null) && $user->can('letters.manage')) {
            $letter = Letter::findOrFail($d['letter_id']);
            array_unshift($files, ['name' => "letter-{$letter->number}.pdf", 'mime' => 'application/pdf', 'content' => $letters->pdf(LetterController::document($letter))]);
        }
        if (! $mailer->send($d['to'], $d['subject'], $d['body'], $files, $user->id, $user->employee?->email)) {
            throw ValidationException::withMessages(['to' => __('لم يُرسل البريد. السبب في السجل أسفل الصفحة.')]);
        }

        return redirect()->route('emails.index')->with('ok', __('أُرسل البريد إلى :v1.', ['v1' => $d['to']]));
    }
}
