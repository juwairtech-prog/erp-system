<?php

namespace App\Modules\Office\Http\Controllers;

use App\Modules\Core\Services\DocumentNumber;
use App\Modules\HR\Models\Employee;
use App\Modules\Office\Models\Letter;
use App\Modules\Office\Models\LetterTemplate;
use App\Modules\Office\Services\Assistant;
use App\Modules\Office\Services\LetterDocument;
use App\Modules\Office\Services\LetterText;
use App\Modules\Purchasing\Http\PurchaseForm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** خطابات الشركة الرسمية، برقم متسلسل وعلى ورق الشركة. */
class LetterController
{
    public function index(Request $request)
    {
        $q = $request->string('q')->trim()->value();

        return view('office.letters', ['letters' => Letter::with('branch')->when($q, fn ($w) => $w->where(fn ($x) => $x->whereLike('subject', "%$q%")->orWhereLike('recipient', "%$q%")->orWhere('number', $q)))->latest('id')->paginate(25)->withQueryString()]);
    }

    public function create(Assistant $assistant)
    {
        PurchaseForm::branch();

        return $this->form(new Letter(['date' => now()->format('Y-m-d')]), $assistant);
    }

    public function store(Request $request, DocumentNumber $numbers)
    {
        $branch = PurchaseForm::branch();
        $data = $this->validated($request);
        $letter = DB::transaction(fn () => Letter::create($data + ['branch_id' => $branch->id, 'user_id' => $request->user()->id, 'number' => $numbers->next($branch, 'letter', (int) substr($data['date'], 0, 4))]));

        return redirect()->route('letters.show', $letter)->with('ok', __('حُفظ الخطاب رقم :v1.', ['v1' => $letter->number]));
    }

    public function show(Letter $letter)
    {
        return view('office.letter', ['letter' => $letter, 'brand' => LetterDocument::brand()]);
    }

    public function edit(Letter $letter, Assistant $assistant)
    {
        return $this->form($letter, $assistant);
    }

    public function update(Request $request, Letter $letter)
    {
        $letter->update($this->validated($request));

        return redirect()->route('letters.show', $letter)->with('ok', __('حُفظ الخطاب رقم :v1.', ['v1' => $letter->number]));
    }

    public function destroy(Letter $letter)
    {
        $letter->delete();

        return redirect()->route('letters.index')->with('ok', __('حُذف الخطاب.'));
    }

    public function export(LetterDocument $letters, Letter $letter, string $format)
    {
        return $letters->download(self::document($letter), $format, $letter->number.' '.$letter->subject);
    }

    public static function document(Letter $l): array
    {
        return ['title' => $l->subject, 'date' => $l->date->format('Y-m-d'), 'number' => $l->number, 'recipient' => $l->recipient, 'body' => $l->body, 'sign' => array_values(array_filter([$l->signatory, LetterDocument::brand()['company_name']])), 'stamp' => true];
    }

    private function form(Letter $letter, Assistant $assistant)
    {
        return view('office.letter-form', ['letter' => $letter, 'engine' => $assistant->engine(), 'templates' => LetterTemplate::whereIn('type', ['letter', 'certificate'])->where('is_active', true)->orderByRaw("type = 'letter' desc")->orderBy('id')->get(['id', 'name', 'body']),
            'words' => LetterText::person(null), 'people' => Employee::working()->with('branch.currency')->orderBy('name')->get()->map(fn ($e) => ['id' => $e->id, 'name' => $e->name, 'words' => array_diff_key(LetterText::person($e), auth()->user()->can('hr.payroll') ? [] : ['salary' => 1, 'basic' => 1])])]);
    }

    private function validated(Request $request): array
    {
        return $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'recipient' => ['required', 'string', 'max:150'], 'subject' => ['required', 'string', 'max:150'], 'body' => ['required', 'string', 'max:10000'], 'signatory' => ['nullable', 'string', 'max:150']]);
    }
}
