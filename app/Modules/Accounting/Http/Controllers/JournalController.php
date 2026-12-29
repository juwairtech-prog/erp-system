<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\ExchangeRate;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\Journal;
use App\Modules\Core\Models\Branch;
use App\Modules\Core\Models\Currency;
use App\Modules\Core\Support\CurrentBranch;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Sales\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class JournalController
{
    public function __construct(private Journal $journal, private CurrentBranch $current) {}

    public function index(Request $request)
    {
        $f = $request->validate(['status' => ['nullable', Rule::in(['draft', 'posted'])], 'q' => ['nullable', 'string', 'max:100'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);

        $entries = JournalEntry::with('branch', 'creator')->withSum('lines as total', 'debit')
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->whereLike('number', "%$v%")->orWhereLike('description', "%$v%")))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('date', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('date', '<=', $v))
            ->orderByDesc('date')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('accounting.journal', ['entries' => $entries]);
    }

    public function create()
    {
        if (! $this->current->branch()) {
            return redirect()->route('journal.index')->withErrors(['entry' => __('اختر الفرع من أعلى الصفحة أولًا، ثم أضف القيد.')]);
        }

        return $this->form(new JournalEntry(['date' => now()->format('Y-m-d')]), $this->current->branch());
    }

    public function store(Request $request)
    {
        // الفرع يأتي من الشاشة التي فُتحت، حتى لو تغيّر الفرع الحالي في نافذة أخرى.
        $branch = $request->user()->accessibleBranches()->findOrFail($request->integer('branch_id'));

        return $this->save($request, $branch);
    }

    public function show(JournalEntry $entry)
    {
        return view('accounting.entry', ['entry' => $entry->load('lines.account', 'lines.party', 'branch.currency', 'creator', 'poster', 'reversalOf', 'reversedBy')]);
    }

    public function edit(JournalEntry $entry)
    {
        abort_if($entry->isPosted(), 403);

        return $this->form($entry->load('lines'), $entry->branch);
    }

    public function update(Request $request, JournalEntry $entry)
    {
        return $this->save($request, $entry->branch, $entry);
    }

    public function post(Request $request, JournalEntry $entry)
    {
        $entry = $this->journal->post($entry, $request->user());

        return redirect()->route('journal.show', $entry)->with('ok', __('رُحّل القيد برقم :v1.', ['v1' => $entry->number]));
    }

    public function reverse(Request $request, JournalEntry $entry)
    {
        if ($entry->source_type) {
            return back()->withErrors(['entry' => __('هذا القيد صادر من مستند آخر. صحّح المستند نفسه.')]);
        }
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $reversal = $this->journal->reverse($entry, $request->user(), $data['date']);

        return redirect()->route('journal.show', $reversal)->with('ok', __('عُكس القيد :v1 بالقيد :v2.', ['v1' => $entry->number, 'v2' => $reversal->number]));
    }

    public function destroy(JournalEntry $entry)
    {
        $this->journal->deleteDraft($entry);

        return redirect()->route('journal.index')->with('ok', __('حُذفت المسودة.'));
    }

    private function save(Request $request, Branch $branch, ?JournalEntry $entry = null)
    {
        $request->merge(['lines' => collect($request->input('lines', []))->filter(fn ($l) => is_array($l) && (filled($l['account_id'] ?? null) || filled($l['debit'] ?? null) || filled($l['credit'] ?? null)))->values()->all()]);
        $money = ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999999999'];
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:2', 'max:200'],
            'lines.*.account_id' => ['required', Rule::in(Account::manual()->pluck('id'))],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.currency_code' => ['nullable', 'exists:currencies,code'],
            'lines.*.exchange_rate' => ['nullable', 'numeric', 'decimal:0,8', 'gt:0', 'max:999999999'],
            'lines.*.party_id' => ['nullable', 'integer'],
            'lines.*.debit' => $money,
            'lines.*.credit' => $money,
        ]);
        // سطور الموردين والعملاء تحمل اسم الطرف، حتى يطابق كشفه الحساب
        [$payable, $receivable] = [Account::system('payable')->id, Account::system('receivable')->id];
        foreach ($data['lines'] as $i => $line) {
            $type = [$payable => 'supplier', $receivable => 'customer'][(int) $line['account_id']] ?? null;
            $id = $type ? ($line['party_id'] ?? null) : null;
            if ($type && ! ($id && ($type === 'supplier' ? Supplier::class : Customer::class)::whereKey($id)->exists())) {
                throw ValidationException::withMessages(["lines.$i.party_id" => $type === 'supplier' ? __('اختر المورد في كل سطر على حساب الموردين.') : __('اختر العميل في كل سطر على حساب العملاء.')]);
            }
            $data['lines'][$i]['party_type'] = $type;
            $data['lines'][$i]['party_id'] = $id;
        }
        $post = $request->input('action') === 'post' && $request->user()->can('journal.post');

        // الحفظ والترحيل معًا: إن رُفض الترحيل لا تبقى مسودة مكررة.
        $entry = DB::transaction(function () use ($request, $branch, $data, $entry, $post) {
            $saved = $this->journal->saveDraft($request->user(), $branch, ['date' => $data['date'], 'description' => $data['description']], $data['lines'], $entry);

            return $post ? $this->journal->post($saved, $request->user()) : $saved;
        }, 3);

        return redirect()->route('journal.show', $entry)->with('ok', $post ? __('رُحّل القيد برقم :v1.', ['v1' => $entry->number]) : __('حُفظت المسودة. لن تظهر في التقارير قبل ترحيلها.'));
    }

    private function form(JournalEntry $entry, Branch $branch)
    {
        $rates = ExchangeRate::query()->where('branch_id', $branch->id)->where('effective_date', '<=', now()->format('Y-m-d'))
            ->orderBy('effective_date')->pluck('rate', 'currency_code')->map(fn ($r) => (float) $r);

        return view('accounting.entry-form', [
            'entry' => $entry, 'branch' => $branch->loadMissing('currency'), 'rates' => $rates, 'currencies' => Currency::all(),
            'parties' => [
                Account::system('payable')->id => ['label' => __('اختر المورد'), 'list' => Supplier::orderBy('name')->get(['id', 'name'])],
                Account::system('receivable')->id => ['label' => __('اختر العميل'), 'list' => Customer::orderBy('name')->get(['id', 'name'])->each(fn ($c) => $c->name = __($c->name))],
            ],
            'accounts' => Account::manual()->orderBy('code')->get(['id', 'code', 'name']),
            'lines' => old('lines', $entry->exists ? $entry->lines->map(fn ($l) => [
                'account_id' => $l->account_id, 'party_id' => $l->party_id, 'description' => $l->description, 'currency_code' => $l->currency_code, 'exchange_rate' => (float) $l->exchange_rate,
                'debit' => (float) $l->foreign_debit ? $l->foreign_debit : '', 'credit' => (float) $l->foreign_credit ? $l->foreign_credit : '',
            ])->all() : [[], []]),
        ]);
    }
}
